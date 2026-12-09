<?php

namespace App\Services;

use App\Enums\AuditCategory;
use App\Models\Event;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;

/** Event business logic: the owner is always the signed-in user (D-25). */
class EventService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Server-side search, filters, sorting and paging (D-24, 07. 7.2).
     *
     * @param  array{search?: ?string, from?: ?string, to?: ?string, when?: ?string, sort?: ?string, direction?: ?string, per_page?: int|string|null}  $filters
     * @return LengthAwarePaginator<int, Event>
     */
    public function list(User $user, array $filters): LengthAwarePaginator
    {
        $query = $user->events();

        if (! empty($filters['search'])) {
            // '!' as escape character works the same in MySQL and SQLite (tests), so % and _ are literal.
            $term = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $filters['search']).'%';
            $query->where(fn ($q) => $q
                ->whereRaw("title LIKE ? ESCAPE '!'", [$term])
                ->orWhereRaw("description LIKE ? ESCAPE '!'", [$term]));
        }

        if (! empty($filters['from'])) {
            $query->where('occurrence', '>=', Carbon::parse($filters['from'])->utc());
        }

        if (! empty($filters['to'])) {
            $query->where('occurrence', '<=', Carbon::parse($filters['to'])->utc());
        }

        match ($filters['when'] ?? null) {
            'past' => $query->where('occurrence', '<', now()),
            'upcoming' => $query->where('occurrence', '>=', now()),
            default => null,
        };

        $direction = $filters['direction'] ?? 'asc';

        // id as a tie-breaker keeps the order stable between pages.
        return $query
            ->orderBy($filters['sort'] ?? 'occurrence', $direction)
            ->orderBy('id', $direction)
            ->paginate((int) ($filters['per_page'] ?? 20))
            ->withQueryString();
    }

    /** @param  array{title: string, occurrence: string, description?: ?string}  $data */
    public function create(User $user, array $data): Event
    {
        $event = new Event([
            'title' => $data['title'],
            'occurrence' => Carbon::parse($data['occurrence'])->utc(),
            'description' => $data['description'] ?? null,
        ]);
        $event->user()->associate($user);
        $event->save();

        $this->audit->log(AuditCategory::Audit, 'event.created', $user, $event);

        return $event;
    }

    public function updateDescription(User $user, Event $event, ?string $description): Event
    {
        $event->update(['description' => $description]);

        $this->audit->log(AuditCategory::Audit, 'event.updated', $user, $event, ['fields' => ['description']]);

        return $event;
    }

    public function delete(User $user, Event $event): void
    {
        $event->delete();

        $this->audit->log(AuditCategory::Audit, 'event.deleted', $user, $event);
    }
}
