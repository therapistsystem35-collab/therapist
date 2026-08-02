<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Exceptions;

use RuntimeException;
use Throwable;

final class GeminiInteractionException extends RuntimeException
{
    public function __construct(
        string $message = '',
        private readonly ?int $httpStatus = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $httpStatus ?? 0, $previous);
    }

    public function httpStatus(): ?int
    {
        return $this->httpStatus;
    }

    /**
     * True when another provider in the failover chain should be tried.
     */
    public function isRetryable(): bool
    {
        if ($this->httpStatus === null) {
            $message = strtolower($this->getMessage());

            return $this->getPrevious() !== null
                || str_contains($message, 'failed to connect')
                || str_contains($message, 'not valid json')
                || str_contains($message, 'no output text')
                || str_contains($message, 'missing capability')
                || str_contains($message, 'unknown capability')
                || str_contains($message, 'confidence out of range');
        }

        return in_array($this->httpStatus, [401, 402, 403, 408, 429, 500, 502, 503, 504], true);
    }
}
