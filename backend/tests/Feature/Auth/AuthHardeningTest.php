<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use RedisException;
use Tests\TestCase;

class AuthHardeningTest extends TestCase
{
    use LogsInUsers, RefreshDatabase;

    public function test_access_token_in_the_query_string_is_not_accepted(): void
    {
        [$accessToken] = $this->login($this->createUser());

        $this->getJson('/api/auth/me?token='.$accessToken)->assertUnauthorized();
    }

    public function test_redis_failure_returns_503(): void
    {
        Route::get('/api/test/redis-down', fn () => throw new RedisException('Connection refused'));

        $this->getJson('/api/test/redis-down')
            ->assertStatus(503)
            ->assertExactJson(['message' => 'Service temporarily unavailable.', 'code' => 'SERVICE_UNAVAILABLE']);
    }

    public function test_jwt_blacklist_uses_its_own_redis_database(): void
    {
        $this->assertSame('jwt', config('cache.stores.jwt.connection'));
        $this->assertEquals(2, config('database.redis.jwt.database'));
    }

    public function test_refresh_is_rate_limited(): void
    {
        foreach (range(1, 30) as $attempt) {
            $this->postJson('/api/auth/refresh')->assertUnauthorized();
        }

        $this->postJson('/api/auth/refresh')->assertStatus(429);
    }
}
