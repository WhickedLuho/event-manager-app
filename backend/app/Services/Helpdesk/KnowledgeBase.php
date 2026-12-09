<?php

namespace App\Services\Helpdesk;

use App\Models\KnowledgeArticle;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Help pages for the bot. The whole knowledge base goes into the prompt
 * (a few pages, no RAG), cached until the next kb:sync (06. 6.6).
 */
class KnowledgeBase
{
    public const CACHE_KEY = 'helpdesk:knowledge-base';

    public function text(): string
    {
        return Cache::rememberForever(self::CACHE_KEY, fn () => KnowledgeArticle::query()
            ->orderBy('slug')
            ->get()
            ->map(fn (KnowledgeArticle $article) => "# {$article->title}\n\n{$article->content}")
            ->implode("\n\n---\n\n"));
    }

    /**
     * Mirrors the markdown files of a directory into knowledge_articles:
     * upsert by slug (file name), delete articles whose file is gone.
     *
     * @return array{created: int, updated: int, unchanged: int, deleted: int}
     */
    public function sync(string $directory): array
    {
        if (! is_dir($directory)) {
            throw new InvalidArgumentException("Knowledge base directory not found: {$directory}");
        }

        $articles = collect(glob(rtrim($directory, '/\\').'/*.md') ?: [])
            // README.md describes the folder itself, it is not a help page.
            ->reject(fn (string $file) => strtolower(basename($file)) === 'readme.md')
            ->map(fn (string $file) => $this->parse($file))
            ->keyBy('slug');

        $summary = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'deleted' => 0];

        DB::transaction(function () use ($articles, &$summary) {
            foreach ($articles as $slug => $data) {
                $article = KnowledgeArticle::updateOrCreate(['slug' => $slug], $data);

                $result = match (true) {
                    $article->wasRecentlyCreated => 'created',
                    $article->wasChanged() => 'updated',
                    default => 'unchanged',
                };
                $summary[$result]++;
            }

            $summary['deleted'] = KnowledgeArticle::query()->whereNotIn('slug', $articles->keys()->all())->delete();
        });

        $this->forget();

        return $summary;
    }

    public function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /** @return array{slug: string, title: string, content: string} */
    private function parse(string $file): array
    {
        $slug = Str::slug(pathinfo($file, PATHINFO_FILENAME));
        $text = str_replace("\r\n", "\n", (string) file_get_contents($file));

        if (preg_match('/^# (.+)$/m', $text, $match, PREG_OFFSET_CAPTURE)) {
            $title = trim($match[1][0]);
            $content = substr($text, $match[0][1] + strlen($match[0][0]));
        } else {
            $title = Str::headline($slug);
            $content = $text;
        }

        return ['slug' => $slug, 'title' => Str::limit($title, 255, ''), 'content' => trim($content)];
    }
}
