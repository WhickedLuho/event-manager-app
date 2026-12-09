<?php

namespace Tests\Feature\Helpdesk;

use App\Models\KnowledgeArticle;
use App\Services\Helpdesk\KnowledgeBase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class KnowledgeSyncTest extends TestCase
{
    use RefreshDatabase;

    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = sys_get_temp_dir().'/kb-sync-'.uniqid();
        File::ensureDirectoryExists($this->directory);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->directory);

        parent::tearDown();
    }

    public function test_sync_upserts_articles_deletes_removed_ones_and_clears_the_cache(): void
    {
        File::put("{$this->directory}/getting-started.md", "# Getting started\n\nSign in with your e-mail.\n");
        File::put("{$this->directory}/events.md", "# Managing events\n\nClick **New event**.\n");
        File::put("{$this->directory}/README.md", "# Knowledge base\n\nNot a help page.\n");
        KnowledgeArticle::create(['slug' => 'events', 'title' => 'Old title', 'content' => 'Old content']);
        KnowledgeArticle::create(['slug' => 'removed', 'title' => 'Removed', 'content' => 'Gone']);
        Cache::forever(KnowledgeBase::CACHE_KEY, 'stale');

        $this->artisan('kb:sync', ['--path' => $this->directory])
            ->expectsOutputToContain('1 created, 1 updated, 0 unchanged, 1 deleted')
            ->assertSuccessful();

        $this->assertSame(['events', 'getting-started'], KnowledgeArticle::query()->orderBy('slug')->pluck('slug')->all());
        $this->assertDatabaseHas('knowledge_articles', [
            'slug' => 'events',
            'title' => 'Managing events',
            'content' => 'Click **New event**.',
        ]);
        $this->assertFalse(Cache::has(KnowledgeBase::CACHE_KEY));
        $this->assertStringContainsString('# Getting started', app(KnowledgeBase::class)->text());
    }

    public function test_a_second_sync_reports_unchanged_articles(): void
    {
        File::put("{$this->directory}/profile.md", "# Profile\n\nChange your password here.");

        $this->artisan('kb:sync', ['--path' => $this->directory])->assertSuccessful();
        $this->artisan('kb:sync', ['--path' => $this->directory])
            ->expectsOutputToContain('0 created, 0 updated, 1 unchanged, 0 deleted')
            ->assertSuccessful();
    }

    public function test_the_default_path_comes_from_config(): void
    {
        File::put("{$this->directory}/faq.md", "# FAQ\n\nAnswers.");
        config(['helpdesk.knowledge_path' => $this->directory]);

        $this->artisan('kb:sync')->assertSuccessful();

        $this->assertDatabaseHas('knowledge_articles', ['slug' => 'faq', 'title' => 'FAQ']);
    }

    public function test_a_missing_directory_fails_without_touching_the_articles(): void
    {
        KnowledgeArticle::create(['slug' => 'events', 'title' => 'Events', 'content' => 'Kept']);

        $this->artisan('kb:sync', ['--path' => $this->directory.'/missing'])->assertFailed();

        $this->assertDatabaseCount('knowledge_articles', 1);
    }
}
