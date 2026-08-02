<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\DTO;

/**
 * Full chat turn for Database capability (Phase D).
 * Orchestrator still accepts CopilotMessageData; capability may promote to this.
 */
final readonly class CopilotTurnData
{
    /**
     * @param  list<array{role: string, text: string}>  $history
     */
    public function __construct(
        public int $therapistId,
        public string $message,
        public string $pageClass,
        public bool $patientMode,
        public CopilotPageContextData $pageContext,
        public array $history = [],
        public string $chatSessionId = '',
        public string $routingMessage = '',
    ) {}

    public static function fromMessageData(
        CopilotMessageData $data,
        ?CopilotPageContextData $pageContext = null,
        array $history = [],
    ): self {
        return new self(
            therapistId: $data->therapistId,
            message: $data->message,
            pageClass: $data->pageClass,
            patientMode: $data->patientMode,
            pageContext: $pageContext ?? $data->pageContext,
            history: $history !== [] ? $history : $data->history,
            chatSessionId: $data->chatSessionId,
            routingMessage: $data->routingMessage,
        );
    }

    public function messageForRouting(): string
    {
        $routing = trim($this->routingMessage);

        return $routing !== '' ? $routing : $this->message;
    }

    public function toMessageData(): CopilotMessageData
    {
        return new CopilotMessageData(
            therapistId: $this->therapistId,
            message: $this->message,
            pageClass: $this->pageClass,
            patientMode: $this->patientMode,
            pageContext: $this->pageContext,
            history: $this->history,
            chatSessionId: $this->chatSessionId,
            routingMessage: $this->routingMessage,
        );
    }
}
