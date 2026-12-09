<?php

namespace Tests\Feature\Events;

use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class EventListTest extends TestCase
{
    use ActsAsApiUser, RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-10 12:00:00');
        $this->user = User::factory()->create();
    }

    private function event(string $title, string $occurrence, ?string $description = null): Event
    {
        return Event::factory()->for($this->user)->create(compact('title', 'occurrence', 'description'));
    }

    /** @return list<string> */
    private function titles(string $query = ''): array
    {
        return $this->getJson('/api/events'.$query, $this->authHeaders($this->user))
            ->assertOk()
            ->json('data.*.title');
    }

    public function test_lists_only_own_events_sorted_by_occurrence(): void
    {
        $this->event('Later', '2026-12-20 10:00:00');
        $this->event('Sooner', '2026-12-11 10:00:00');
        Event::factory()->create(['title' => 'Someone else']);

        $this->assertSame(['Sooner', 'Later'], $this->titles());
    }

    public function test_searches_title_and_description(): void
    {
        $this->event('Dentist', '2026-12-11 10:00:00');
        $this->event('Lunch', '2026-12-12 10:00:00', 'with the dentist team');
        $this->event('Gym', '2026-12-13 10:00:00');

        $this->assertSame(['Dentist', 'Lunch'], $this->titles('?search=dentist'));
    }

    public function test_search_treats_wildcards_literally(): void
    {
        $this->event('100% done', '2026-12-11 10:00:00');
        $this->event('Other', '2026-12-12 10:00:00');

        $this->assertSame(['100% done'], $this->titles('?search=%25'));
    }

    public function test_filters_past_and_upcoming(): void
    {
        $this->event('Yesterday', '2026-12-09 10:00:00');
        $this->event('Tomorrow', '2026-12-11 10:00:00');

        $this->assertSame(['Yesterday'], $this->titles('?when=past'));
        $this->assertSame(['Tomorrow'], $this->titles('?when=upcoming'));
    }

    public function test_filters_by_date_range(): void
    {
        $this->event('Before', '2026-12-01 10:00:00');
        $this->event('Inside', '2026-12-05 10:00:00');
        $this->event('After', '2026-12-09 10:00:00');

        $range = '?from='.urlencode('2026-12-04T23:00:00Z').'&to='.urlencode('2026-12-06T22:59:59Z');
        $this->assertSame(['Inside'], $this->titles($range));
    }

    public function test_accepts_an_open_ended_range(): void
    {
        $this->event('Early', '2026-12-01 10:00:00');
        $this->event('Late', '2026-12-20 10:00:00');

        $this->assertSame(['Early'], $this->titles('?to='.urlencode('2026-12-10T00:00:00Z')));
        $this->assertSame(['Late'], $this->titles('?from='.urlencode('2026-12-10T00:00:00Z')));
    }

    public function test_sorts_by_title_descending(): void
    {
        $this->event('Alpha', '2026-12-11 10:00:00');
        $this->event('Charlie', '2026-12-12 10:00:00');
        $this->event('Bravo', '2026-12-13 10:00:00');

        $this->assertSame(['Charlie', 'Bravo', 'Alpha'], $this->titles('?sort=title&direction=desc'));
    }

    public function test_paginates_with_allowed_page_sizes(): void
    {
        Event::factory()->count(25)->for($this->user)->create();

        $this->getJson('/api/events?per_page=20&page=2', $this->authHeaders($this->user))
            ->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('meta.total', 25)
            ->assertJsonPath('meta.last_page', 2);
    }

    public function test_rejects_invalid_parameters(): void
    {
        $this->getJson('/api/events?per_page=7&sort=password&when=soon&from=2026-12-10&to=2026-12-01', $this->authHeaders($this->user))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['per_page', 'sort', 'when', 'to']);
    }

    public function test_soft_deleted_events_are_not_listed(): void
    {
        $this->event('Kept', '2026-12-11 10:00:00');
        $this->event('Deleted', '2026-12-12 10:00:00')->delete();

        $this->assertSame(['Kept'], $this->titles());
    }
}
