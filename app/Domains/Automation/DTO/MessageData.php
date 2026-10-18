<?php

declare(strict_types=1);

namespace App\Domains\Automation\DTO;

final readonly class MessageData
{
    public function __construct(
        public string $to,
        public string $body,
        public array $variables = [],
        public ?string $contentSid = null,
        public ?string $templateKey = null,
        public ?int $therapistId = null,
        public ?int $userId = null,
    ) {}
}
