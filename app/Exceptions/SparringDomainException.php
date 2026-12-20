<?php

namespace App\Exceptions;

use Exception;
use Throwable;

class SparringDomainException extends Exception
{
    public function __construct(
        string $message,
        protected int $httpStatus = 409,
        protected string $errorCode = 'SPARRING_CONFLICT',
        ?Throwable $previous = null
    ) {
        parent::__construct($message, 0, $previous);
    }

    public function getHttpStatus(): int
    {
        return $this->httpStatus;
    }

    public function getErrorCode(): string
    {
        return $this->errorCode;
    }
}
