<?php

namespace Tests\Feature\Events;

use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EventCrudTest extends TestCase
{
    use ActsAsApiUser, RefreshDatabase;

    public function test_user_creates_an_event_owned_by_them(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/events', [
            'title' => 'Team meeting',
            'occurrence' => '2026-12-20T10:30:00+01:00',
            'description' => 'Weekly sync',
        ], $this->authHeaders($user))
            ->assertCreated()
            ->assertJsonPath('data.title', 'Team meeting')
            ->assertJsonPath('data.occurrence', '2026-12-20T09:30:00Z');

        $this->assertDatabaseHas('events', ['user_id' => $user->id, 'title' => 'Team meeting']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'event.created', 'user_id' => $user->id]);
    }

    public function test_owner_cannot_be_chosen_by_the_client(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $this->postJson('/api/events', [
            'title' => 'Sneaky',
            'occurrence' => '2026-12-20T10:00:00Z',
            'user_id' => $other->id,
        ], $this->authHeaders($user))->assertCreated();

        $this->assertDatabaseHas('events', ['title' => 'Sneaky', 'user_id' => $user->id]);
    }

    public function test_title_and_occurrence_are_required(): void
    {
        $this->postJson('/api/events', ['description' => str_repeat('x', 5001)], $this->authHeaders(User::factory()->create()))
            ->assertUnprocessable()
            ->assertJsonPath('code', 'VALIDATION_FAILED')
            ->assertJsonValidationErrors(['title', 'occurrence', 'description']);
    }

    public function test_past_events_are_allowed(): void
    {
        $this->postJson('/api/events', ['title' => 'Last year', 'occurrence' => '2025-01-10T08:00:00Z'], $this->authHeaders(User::factory()->create()))
            ->assertCreated();
    }

    public function test_only_the_description_can_change(): void
    {
        $event = Event::factory()->create(['title' => 'Original', 'description' => 'Old']);
        $headers = $this->authHeaders($event->user);

        $this->patchJson("/api/events/{$event->id}", ['description' => 'New'], $headers)
            ->assertOk()
            ->assertJsonPath('data.description', 'New');

        $this->patchJson("/api/events/{$event->id}", ['description' => 'X', 'title' => 'Changed'], $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['title']);

        $this->assertSame('Original', $event->fresh()->title);
        $this->assertDatabaseHas('audit_logs', ['action' => 'event.updated', 'entity_id' => $event->id]);
    }

    public function test_description_can_be_cleared(): void
    {
        $event = Event::factory()->create(['description' => 'Something']);

        $this->patchJson("/api/events/{$event->id}", ['description' => ''], $this->authHeaders($event->user))
            ->assertOk()
            ->assertJsonPath('data.description', null);
    }

    public function test_delete_is_a_soft_delete(): void
    {
        $event = Event::factory()->create();
        $headers = $this->authHeaders($event->user);

        $this->deleteJson("/api/events/{$event->id}", [], $headers)->assertNoContent();

        $this->assertSoftDeleted($event);
        $this->getJson("/api/events/{$event->id}", $headers)->assertNotFound();
        $this->assertDatabaseHas('audit_logs', ['action' => 'event.deleted', 'entity_id' => $event->id]);
    }

    public function test_foreign_events_look_like_they_do_not_exist(): void
    {
        $event = Event::factory()->create();
        $headers = $this->authHeaders(User::factory()->agent()->create());

        $this->getJson("/api/events/{$event->id}", $headers)->assertNotFound()->assertJsonPath('code', 'NOT_FOUND');
        $this->patchJson("/api/events/{$event->id}", ['description' => 'Hacked'], $headers)->assertNotFound();
        $this->deleteJson("/api/events/{$event->id}", [], $headers)->assertNotFound();

        $this->assertNotSame('Hacked', $event->fresh()->description);
        $this->assertNotSoftDeleted($event);
    }

    public function test_events_require_a_changed_initial_password(): void
    {
        $user = User::factory()->mustChangePassword()->create();

        $this->getJson('/api/events', $this->authHeaders($user))
            ->assertForbidden()
            ->assertJsonPath('code', 'PASSWORD_CHANGE_REQUIRED');
    }

    public function test_events_require_authentication(): void
    {
        $this->getJson('/api/events')->assertUnauthorized();
    }
}
