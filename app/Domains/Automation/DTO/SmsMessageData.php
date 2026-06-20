<?php

declare(strict_types=1);

namespace App\Domains\Automation\DTO;

final readonly class SmsMessageData
{
    public function __construct(
        public string $to,
        public string $body,
    ) {}
}
