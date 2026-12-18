<?php

namespace App\Exceptions;

use Exception;

class EventDomainException extends Exception
{
    public function __construct(
        string $message,
        public readonly int $statusCode = 409,
        public readonly string $errorCode = 'EVENT_DOMAIN_ERROR',
        public readonly array $context = []
    ) {
        parent::__construct($message, $statusCode);
    }
}
