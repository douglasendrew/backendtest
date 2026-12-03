<?php

namespace App\Exceptions;

use RuntimeException;

class GatewayException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $statusCode = 502,
        public readonly string $errorCode = 'gateway_error',
        public readonly ?array $details = null,
    ) {
        parent::__construct($message, $statusCode);
    }
}
