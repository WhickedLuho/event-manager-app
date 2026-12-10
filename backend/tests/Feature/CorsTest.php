<?php

namespace Tests\Feature;

use Tests\TestCase;

class CorsTest extends TestCase
{
    public function test_only_the_swagger_ui_origin_is_allowed(): void
    {
        $this->getJson('/api/health', ['Origin' => 'http://localhost:8460'])
            ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:8460');

        $response = $this->getJson('/api/health', ['Origin' => 'https://evil.example']);

        $this->assertNotSame('https://evil.example', $response->headers->get('Access-Control-Allow-Origin'));
        $this->assertNotSame('*', $response->headers->get('Access-Control-Allow-Origin'));
    }

    public function test_credentials_are_never_allowed_cross_origin(): void
    {
        $this->getJson('/api/health', ['Origin' => 'http://localhost:8460'])
            ->assertHeaderMissing('Access-Control-Allow-Credentials');
    }
}
