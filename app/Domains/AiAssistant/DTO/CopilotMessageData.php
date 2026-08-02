<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\DTO;

final readonly class CopilotMessageData
{
    /**
     * @param  list<array{role: string, text: string}>  $history
     */
    public function __construct(
        public int $therapistId,
        public string $message,
        public string $pageClass,
        public bool $patientMode,
        public CopilotPageContextData $pageContext = new CopilotPageContextData,
        public array $history = [],
        public string $chatSessionId = '',
    ) {}
}
