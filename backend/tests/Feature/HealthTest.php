<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Redis;
use RuntimeException;
use Tests\TestCase;

class HealthTest extends TestCase
{
    public function test_it_reports_ok_when_dependencies_are_reachable(): void
    {
        Redis::shouldReceive('connection->ping')->andReturn(true);

        $this->getJson('/api/health')
            ->assertOk()
            ->assertExactJson([
                'status' => 'ok',
                'checks' => ['database' => 'ok', 'redis' => 'ok'],
            ]);
    }

    public function test_it_reports_failure_without_leaking_details(): void
    {
        Redis::shouldReceive('connection->ping')->andThrow(new RuntimeException('secret detail'));

        $this->getJson('/api/health')
            ->assertStatus(503)
            ->assertJsonPath('status', 'fail')
            ->assertJsonPath('checks.redis', 'fail')
            ->assertDontSee('secret detail');
    }
}
