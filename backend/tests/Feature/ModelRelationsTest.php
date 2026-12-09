<?php

namespace Tests\Feature;

use App\Enums\ConversationStatus;
use App\Models\Conversation;
use App\Models\Event;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ModelRelationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_core_relations_work(): void
    {
        $user = User::factory()->create();
        $agent = User::factory()->agent()->create();
        $event = Event::factory()->for($user)->create();

        $conversation = Conversation::factory()->for($user)->waitingForAgent()->create();
        $conversation->agent()->associate($agent)->save();
        Message::factory()->for($conversation)->create();

        $this->assertTrue($user->events->contains($event));
        $this->assertTrue($agent->isAgent());
        $this->assertFalse($user->isAgent());
        $this->assertSame(ConversationStatus::WaitingForAgent, $conversation->fresh()->status);
        $this->assertSame($agent->id, $conversation->fresh()->agent->id);
        $this->assertCount(1, $conversation->messages);
    }

    public function test_soft_deleted_events_are_hidden(): void
    {
        $event = Event::factory()->create();
        $event->delete();

        $this->assertSame(0, Event::count());
        $this->assertSame(1, Event::withTrashed()->count());
    }

    public function test_mfa_secret_is_encrypted_at_rest(): void
    {
        $user = User::factory()->create();
        $user->mfa_secret = 'JBSWY3DPEHPK3PXP';
        $user->save();

        $raw = DB::table('users')->where('id', $user->id)->value('mfa_secret');

        $this->assertNotSame('JBSWY3DPEHPK3PXP', $raw);
        $this->assertSame('JBSWY3DPEHPK3PXP', $user->fresh()->mfa_secret);
    }
}
