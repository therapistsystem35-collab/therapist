<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Capabilities;

use App\Domains\AiAssistant\Capabilities\Reject\RefusalCopy;
use App\Domains\AiAssistant\DTO\CapabilityRouteResult;
use App\Domains\AiAssistant\DTO\CopilotMessageData;
use App\Domains\AiAssistant\DTO\CopilotReplyData;
use App\Domains\AiAssistant\Enums\CopilotCapability;
use App\Domains\AiAssistant\Enums\RejectCapabilitySource;
use App\Domains\AiAssistant\Enums\RejectCode;
use App\Domains\AiAssistant\Interface\Services\ICopilotCapability;
use App\Domains\AiAssistant\Support\AiAssistantDebug;
use Illuminate\Support\Facades\Log;

final class RejectCapability implements ICopilotCapability
{
    public const WELCOME_TEXT = "Hello! How can I help you today? I can look up your patients, appointments, sessions, exercises, and practice stats — or help you find your way around TheraLink.";

    /** Default composed refusal (OtherOfftopic). Prefer RefusalCopy::for(). */
    public const REFUSAL_TEXT = RefusalCopy::DEFAULT.' '.RefusalCopy::REDIRECT;

    public function capability(): CopilotCapability
    {
        return CopilotCapability::Reject;
    }

    public function handle(CopilotMessageData $data, CapabilityRouteResult $route): CopilotReplyData
    {
        if ($this->isGreetingOrCourtesy($data->message)) {
            AiAssistantDebug::step('reject.welcome', [
                'therapist_id' => $data->therapistId,
            ]);

            return new CopilotReplyData(
                capability: CopilotCapability::Reject,
                confidence: $route->confidence,
                text: self::WELCOME_TEXT,
            );
        }

        // V1 is template-only. reject_uses_llm is reserved; LLM rephrase is not implemented.
        if ((bool) config('ai-assistant.reject_uses_llm', false)) {
            AiAssistantDebug::step('reject.llm_flag_ignored', [
                'note' => 'reject_uses_llm=true but V1 always uses templates',
            ]);
        }

        return self::refuse(
            code: $route->rejectCode ?? RejectCode::OtherOfftopic,
            confidence: $route->confidence,
            source: RejectCapabilitySource::Orchestrator,
            therapistId: $data->therapistId,
            message: $data->message,
        );
    }

    /**
     * Downstream handoff for sibling capabilities (Database / Medical / UI Help).
     * Always template-only — never tools or LLM.
     */
    public static function refuse(
        RejectCode $code,
        float $confidence = 1.0,
        RejectCapabilitySource $source = RejectCapabilitySource::Orchestrator,
        ?int $therapistId = null,
        ?string $message = null,
    ): CopilotReplyData {
        $text = RefusalCopy::for($code);

        self::logRefusal($code, $source, $therapistId, $message);

        return new CopilotReplyData(
            capability: CopilotCapability::Reject,
            confidence: $confidence,
            text: $text,
        );
    }

    private static function logRefusal(
        RejectCode $code,
        RejectCapabilitySource $source,
        ?int $therapistId,
        ?string $message,
    ): void {
        $payload = array_filter([
            'reject_code' => $code->value,
            'capability_source' => $source->value,
            'therapist_id' => $therapistId,
            'message_hash' => $message !== null && $message !== ''
                ? substr(hash('sha256', $message), 0, 16)
                : null,
        ], static fn (mixed $v): bool => $v !== null);

        Log::info('ai_assistant.reject', $payload);

        AiAssistantDebug::step('reject.refuse', $payload);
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
