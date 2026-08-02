<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Support;

use App\Domains\AiAssistant\DTO\CopilotPageContextData;

/**
 * Merge page-context hint ids into tool args when the model omitted them.
 * Never overrides an explicit non-empty argument. Auth still happens in tools.
 */
final class InjectPageContextHints
{
    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public static function merge(array $arguments, CopilotPageContextData $ctx): array
    {
        if (self::missing($arguments, 'patient_id') && $ctx->patientId !== null) {
            $arguments['patient_id'] = $ctx->patientId;
        }

        if (self::missing($arguments, 'case_id') && $ctx->caseId !== null) {
            $arguments['case_id'] = $ctx->caseId;
        }

        if (self::missing($arguments, 'session_id') && $ctx->sessionId !== null) {
            $arguments['session_id'] = $ctx->sessionId;
        }

        return $arguments;
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private static function missing(array $arguments, string $key): bool
    {
        if (! array_key_exists($key, $arguments)) {
            return true;
        }

        $value = $arguments[$key];

        return $value === null || $value === '' || $value === 0 || $value === '0';
    }
}
