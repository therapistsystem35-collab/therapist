<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\DTO;

final readonly class CopilotMessageData
{
    public function __construct(
        public int $therapistId,
        public string $message,
        public string $pageClass,
        public bool $patientMode,
    ) {}
}
