<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Capabilities;

use App\Domains\AiAssistant\DTO\CapabilityRouteResult;
use App\Domains\AiAssistant\DTO\CopilotMessageData;
use App\Domains\AiAssistant\DTO\CopilotReplyData;
use App\Domains\AiAssistant\Enums\CopilotCapability;
use App\Domains\AiAssistant\Enums\RejectCode;
use App\Domains\AiAssistant\Interface\Services\ICopilotCapability;

final class RejectCapability implements ICopilotCapability
{
    public const WELCOME_TEXT = "Hello! How can I help you today? I can look up your patients, appointments, sessions, exercises, and practice stats — or help you find your way around TheraLink.";

    public const REFUSAL_TEXT = "I'm here for Therapist Management System work — your patients, schedule, sessions, exercises, practice stats, and how to use TheraLink. I can't help with that specific request, but ask me anything in those areas.";

    public function capability(): CopilotCapability
    {
        return CopilotCapability::Reject;
    }

    public function handle(CopilotMessageData $data, CapabilityRouteResult $route): CopilotReplyData
    {
        return new CopilotReplyData(
            capability: CopilotCapability::Reject,
            confidence: $route->confidence,
            text: $this->replyFor($data->message),
        );
    }

    private function replyFor(string $message): string
    {
        if ($this->isGreetingOrCourtesy($message)) {
            return self::WELCOME_TEXT;
        }

        return $this->textFor(RejectCode::OtherOfftopic);
    }

    /**
     * Phase B will replace this with RefusalCopy::for($code). Until then every code
     * returns the default refusal template.
     */
    private function textFor(?RejectCode $code): string
    {
        return match ($code) {
            default => self::REFUSAL_TEXT,
        };
    }

    private function isGreetingOrCourtesy(string $message): bool
    {
        $normalized = mb_strtolower(trim($message));
        $normalized = preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $normalized) ?? $normalized;
        $normalized = trim(preg_replace('/\s+/u', ' ', $normalized) ?? $normalized);

        if ($normalized === '') {
            return true;
        }

        $patterns = [
            '/^(hi|hello|hey|howdy|yo|hiya)( there| everyone| team)?$/u',
            '/^good (morning|afternoon|evening|day)$/u',
            '/^(thanks|thank you|thx|ty)( so much| a lot)?$/u',
            '/^(ok|okay|cool|great|nice|sure|alright)$/u',
            '/^(bye|goodbye|see you|cya|later)$/u',
            '/^how (are|r) (you|u)( doing| today)?$/u',
            '/^(hi|hello|hey)\b.{0,24}$/u',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $normalized) === 1) {
                return true;
            }
        }

        return false;
    }
}
