<?php

namespace App\Http\Controllers;

use App\Http\Requests\Events\ListEventsRequest;
use App\Http\Requests\Events\StoreEventRequest;
use App\Http\Requests\Events\UpdateEventRequest;
use App\Http\Resources\EventResource;
use App\Models\Event;
use App\Services\EventService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class EventController extends Controller
{
    public function __construct(private readonly EventService $events) {}

    public function index(ListEventsRequest $request): AnonymousResourceCollection
    {
        return EventResource::collection($this->events->list($request->user(), $request->validated()));
    }

    public function store(StoreEventRequest $request): EventResource
    {
        return new EventResource($this->events->create($request->user(), $request->validated()));
    }

    public function show(Event $event): EventResource
    {
        Gate::authorize('view', $event);

        return new EventResource($event);
    }

    public function update(UpdateEventRequest $request, Event $event): EventResource
    {
        Gate::authorize('update', $event);

        return new EventResource(
            $this->events->updateDescription($request->user(), $event, $request->validated('description')),
        );
    }

    public function destroy(Request $request, Event $event): Response
    {
        Gate::authorize('delete', $event);

        $this->events->delete($request->user(), $event);

        return response()->noContent();
    }
}
