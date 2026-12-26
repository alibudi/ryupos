<?php

namespace App\Core\Tenancy\Exceptions;

use RuntimeException;

class OnboardingIdempotencyConflictException extends RuntimeException
{
    public function __construct(string $message = 'Idempotency key has already been used with a different onboarding payload.')
    {
        parent::__construct($message);
    }
}
