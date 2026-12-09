<?php

namespace Tests\Feature;

use App\Exceptions\ApiException;
use App\Models\Event;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\Access\Response;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

class ApiErrorFormatTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::prefix('api/test')->group(function () {
            Route::post('/validate', fn (Request $request) => $request->validate(['title' => 'required']));
            Route::get('/crash', fn () => throw new RuntimeException('internal secret detail'));
            Route::get('/unauthenticated', fn () => throw new AuthenticationException);
            Route::get('/forbidden', fn () => throw new AuthorizationException);
            Route::get('/hidden', fn () => Response::denyAsNotFound()->authorize());
            Route::get('/missing-model', fn () => Event::findOrFail(999));
            Route::get('/throttled', fn () => throw new ThrottleRequestsException(headers: ['Retry-After' => 60]));
            Route::get('/custom', fn () => throw new ApiException(403, 'PASSWORD_CHANGE_REQUIRED', 'Password change required.'));
        });
    }

    public function test_unknown_route_returns_not_found(): void
    {
        $this->getJson('/api/does-not-exist')
            ->assertNotFound()
            ->assertExactJson(['message' => 'Resource not found.', 'code' => 'NOT_FOUND']);
    }

    public function test_validation_error_lists_fields(): void
    {
        $this->postJson('/api/test/validate')
            ->assertUnprocessable()
            ->assertJsonPath('code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['message', 'code', 'errors' => ['title']]);
    }

    public function test_unexpected_error_hides_details(): void
    {
        $this->getJson('/api/test/crash')
            ->assertStatus(500)
            ->assertExactJson(['message' => 'Something went wrong.', 'code' => 'SERVER_ERROR'])
            ->assertDontSee('internal secret detail');
    }

    public function test_api_exception_keeps_its_code(): void
    {
        $this->getJson('/api/test/custom')
            ->assertForbidden()
            ->assertExactJson(['message' => 'Password change required.', 'code' => 'PASSWORD_CHANGE_REQUIRED']);
    }

    public function test_unauthenticated_returns_401(): void
    {
        $this->getJson('/api/test/unauthenticated')
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Unauthenticated.', 'code' => 'UNAUTHENTICATED']);
    }

    public function test_forbidden_returns_403(): void
    {
        $this->getJson('/api/test/forbidden')
            ->assertForbidden()
            ->assertJsonPath('code', 'FORBIDDEN');
    }

    public function test_deny_as_not_found_returns_404(): void
    {
        $this->getJson('/api/test/hidden')
            ->assertNotFound()
            ->assertJsonPath('code', 'NOT_FOUND');
    }

    public function test_missing_model_returns_404(): void
    {
        $this->getJson('/api/test/missing-model')
            ->assertNotFound()
            ->assertJsonPath('code', 'NOT_FOUND');
    }

    public function test_throttled_request_returns_429_with_retry_after(): void
    {
        $this->getJson('/api/test/throttled')
            ->assertStatus(429)
            ->assertJsonPath('code', 'RATE_LIMITED')
            ->assertHeader('Retry-After', '60');
    }
}
