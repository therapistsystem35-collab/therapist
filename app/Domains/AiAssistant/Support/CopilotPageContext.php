<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Support;

use App\Domains\AiAssistant\DTO\CopilotPageContextData;

/**
 * Formats page context for prompts / hint injection (Phase D).
 */
final class CopilotPageContext
{
    public static function toPromptBlurb(CopilotPageContextData $ctx): string
    {
        $parts = [];

        if ($ctx->patientId !== null) {
            $parts[] = 'patient_id='.$ctx->patientId;
        }

        if ($ctx->caseId !== null) {
            $parts[] = 'case_id='.$ctx->caseId;
        }

        if ($ctx->sessionId !== null) {
            $parts[] = 'session_id='.$ctx->sessionId;
        }

        if ($parts === []) {
            return 'Page context: (none)';
        }

        return 'Page context (hint only, still authorize): '.implode(', ', $parts);
    }
}
