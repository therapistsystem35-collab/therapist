<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Capabilities\Reject;

use App\Domains\AiAssistant\Enums\RejectCode;

/**
 * Deterministic EN refusal templates (Phase B). Never improvised by the LLM.
 */
final class RefusalCopy
{
    public const DEFAULT = "I'm designed to assist with the Therapist Management System — your patient data, navigating the app, and clinic-approved medical knowledge. I can't help with unrelated topics.";

    public const REDIRECT = 'Try asking about your patients or appointments, how to do something in TheraLink, or an approved condition/exercise topic.';

    public const MUTATION_EXTRA = "In this version I can look up information, but I can't change records. Use the app screens to make changes.";

    public const UNAPPROVED_MEDICAL_EXTRA = "I only share clinic-approved education topics. For patient-specific decisions, use clinical judgment and the patient's chart.";

    public const PROGRAMMING_EXTRA = "I can't help with general programming. I can help with using TheraLink features.";

    public static function for(?RejectCode $code): string
    {
        $code ??= RejectCode::OtherOfftopic;

        $parts = [self::DEFAULT];

        $extra = match ($code) {
            RejectCode::Mutation => self::MUTATION_EXTRA,
            RejectCode::UnapprovedMedical => self::UNAPPROVED_MEDICAL_EXTRA,
            RejectCode::Programming => self::PROGRAMMING_EXTRA,
            default => null,
        };

        if ($extra !== null) {
            $parts[] = $extra;
        }

        $parts[] = self::REDIRECT;

        return implode(' ', $parts);
    }
}
