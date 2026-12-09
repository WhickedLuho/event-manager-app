<?php

namespace Tests\Feature;

use App\Enums\AuditCategory;
use App\Models\Event;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditLoggerTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_stores_an_entry_without_secrets(): void
    {
        $user = User::factory()->create();
        $event = Event::factory()->for($user)->create();

        $entry = app(AuditLogger::class)->log(AuditCategory::Audit, 'event.created', $user, $event, [
            'title' => 'Team meeting',
            'password' => 'hunter2',
            'nested' => ['refresh_token' => 'abc', 'kept' => 1],
            'mfaCode' => '123456',
        ]);

        $entry->refresh();

        $this->assertSame(AuditCategory::Audit, $entry->category);
        $this->assertSame('event.created', $entry->action);
        $this->assertSame($user->id, $entry->user_id);
        $this->assertSame('Event', $entry->entity_type);
        $this->assertSame($event->id, $entry->entity_id);
        $this->assertNotNull($entry->ip_address);
        $this->assertSame(['title' => 'Team meeting', 'nested' => ['kept' => 1]], $entry->metadata);
    }
}
