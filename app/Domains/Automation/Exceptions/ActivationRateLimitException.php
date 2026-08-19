<?php

declare(strict_types=1);

namespace App\Domains\Automation\Exceptions;

use RuntimeException;

final class ActivationRateLimitException extends RuntimeException
{
    public const string TYPE_SENDER = 'sender';

    public const string TYPE_PATIENT = 'patient';

    public function __construct(
        string $message,
        private readonly string $limitType,
    ) {
        parent::__construct($message);
    }

    public static function sender(string $message): self
    {
        return new self($message, self::TYPE_SENDER);
    }

    public static function patient(string $message): self
    {
        return new self($message, self::TYPE_PATIENT);
    }

    public function limitType(): string
    {
        return $this->limitType;
    }

    public function isSenderLimit(): bool
    {
        return $this->limitType === self::TYPE_SENDER;
    }
}
