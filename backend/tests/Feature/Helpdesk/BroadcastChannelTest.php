<?php

namespace Tests\Feature\Helpdesk;

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Events\ActsAsApiUser;
use Tests\TestCase;

/** POST /api/broadcasting/auth with the JWT, against a Reverb (Pusher protocol) broadcaster. */
class BroadcastChannelTest extends TestCase
{
    use ActsAsApiUser, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Tests run with the null broadcaster, which authorises nothing; signing is local, no server needed.
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb' => [
                'driver' => 'reverb',
                'key' => 'test-key',
                'secret' => 'test-secret',
                'app_id' => 'test-app',
                'options' => ['host' => 'localhost', 'port' => 8080, 'scheme' => 'http', 'useTLS' => false],
            ],
        ]);
        Broadcast::forgetDrivers();
        require base_path('routes/channels.php');
    }

    public function test_the_owner_and_agents_may_join_a_conversation_channel(): void
    {
        $conversation = Conversation::factory()->create();
        $channel = "private-conversation.{$conversation->id}";

        $this->authorizeChannel($channel, $conversation->user)->assertOk()->assertJsonStructure(['auth']);
        $this->authorizeChannel($channel, User::factory()->agent()->create())->assertOk();
        $this->authorizeChannel($channel, User::factory()->create())->assertForbidden();
    }

    public function test_only_agents_may_join_the_agents_channel(): void
    {
        $this->authorizeChannel('private-helpdesk.agents', User::factory()->agent()->create())->assertOk();
        $this->authorizeChannel('private-helpdesk.agents', User::factory()->create())->assertForbidden();
    }

    public function test_only_the_user_may_join_their_own_user_channel(): void
    {
        $user = User::factory()->create();
        $channel = "private-user.{$user->id}";

        $this->authorizeChannel($channel, $user)->assertOk()->assertJsonStructure(['auth']);
        $this->authorizeChannel($channel, User::factory()->create())->assertForbidden();
        $this->authorizeChannel($channel, User::factory()->agent()->create())->assertForbidden();
    }

    public function test_guests_cannot_authorize_channels(): void
    {
        $this->postJson('/api/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => 'private-helpdesk.agents'])
            ->assertUnauthorized();
    }

    private function authorizeChannel(string $channel, User $user): TestResponse
    {
        return $this->postJson('/api/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => $channel,
        ], $this->authHeaders($user));
    }
}
