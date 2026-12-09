<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * An expected API error with its own machine-readable code,
 * e.g. new ApiException(403, 'PASSWORD_CHANGE_REQUIRED', 'Password change required.').
 */
class ApiException extends RuntimeException
{
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
    ) {
        parent::__construct($message);
    }
}
