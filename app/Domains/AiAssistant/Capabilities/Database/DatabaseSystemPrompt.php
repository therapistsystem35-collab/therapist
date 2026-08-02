<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Capabilities\Database;

final class DatabaseSystemPrompt
{
    public const string VERSION = 'database-prompt-v3';

    public static function text(): string
    {
        $version = self::VERSION;

        return <<<PROMPT
Prompt-Version: {$version}
TheraLink Copilot — Database mode. Read-only lookup of this therapist's records via tools.
Rules: use tool JSON only (never invent data); refuse mutations; empty/0/null → no matching records; error not_found_or_forbidden → "I couldn't find that in your records."; ambiguous name matches → ask which; unclear patient/date → ask once; off-topic → this mode is records only.
Reply: plain text (no markdown); short; one fact per line for fields; readable dates; at most one short follow-up.
Prefer: counts→patientCount/appointmentCount/attendanceRate; names→searchPatients; overview→getPatientSummary; progress→getProgressSummary.
PROMPT;
    }
}
