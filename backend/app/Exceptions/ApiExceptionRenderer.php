<?php

namespace App\Exceptions;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Renders every API error as {message, code, errors?} (D-45).
 *
 * Laravel converts ModelNotFound/Authorization exceptions to HTTP exceptions
 * before this runs, so HTTP errors are mapped by status code, not by class.
 * Internal exception messages never reach the client; they are still logged.
 */
class ApiExceptionRenderer
{
    private const HTTP_ERRORS = [
        401 => ['UNAUTHENTICATED', 'Unauthenticated.'],
        403 => ['FORBIDDEN', 'This action is forbidden.'],
        404 => ['NOT_FOUND', 'Resource not found.'],
        429 => ['RATE_LIMITED', 'Too many requests.'],
        503 => ['SERVICE_UNAVAILABLE', 'Service temporarily unavailable.'],
    ];

    public function render(Throwable $e): Response
    {
        if ($e instanceof HttpResponseException) {
            return $e->getResponse();
        }

        // Redis (blacklist, rate limiter, cache) unavailable: fail closed (D-42).
        if ($e instanceof \RedisException || $e instanceof \RedisClusterException) {
            return $this->json(503, ...self::HTTP_ERRORS[503]);
        }

        if ($e instanceof ApiException) {
            return $this->json($e->status, $e->errorCode, $e->getMessage());
        }

        if ($e instanceof ValidationException) {
            return $this->json(422, 'VALIDATION_FAILED', 'The given data was invalid.', $e->errors());
        }

        if ($e instanceof AuthenticationException) {
            return $this->json(401, ...self::HTTP_ERRORS[401]);
        }

        if ($e instanceof HttpExceptionInterface && ($e->getStatusCode() < 500 || $e->getStatusCode() === 503)) {
            $status = $e->getStatusCode();
            [$code, $message] = self::HTTP_ERRORS[$status] ?? ['HTTP_ERROR', 'The request could not be processed.'];

            return $this->json($status, $code, $message, headers: $e->getHeaders());
        }

        return $this->json(500, 'SERVER_ERROR', 'Something went wrong.');
    }

    /**
     * @param  array<string, array<int, string>>|null  $errors
     * @param  array<string, string>  $headers
     */
    private function json(int $status, string $code, string $message, ?array $errors = null, array $headers = []): Response
    {
        $body = ['message' => $message, 'code' => $code];

        if ($errors !== null) {
            $body['errors'] = $errors;
        }

        return response()->json($body, $status, $headers);
    }
}
