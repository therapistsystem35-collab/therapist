<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Capabilities\Database;

use App\Domains\AiAssistant\Enums\ToolDomain;
use App\Domains\AiAssistant\Enums\ToolProfile;
use App\Domains\AiAssistant\Support\ToolDomainManifest;

final class DatabaseSystemPrompt
{
    public const string VERSION = 'database-prompt-v6';

    public static function text(?ToolDomain $domain = null, ?ToolProfile $profile = null): string
    {
        $version = self::VERSION;
        $domain = $domain ?? ToolDomain::General;
        $profile = $profile ?? ToolProfile::Basic;
        $description = ToolDomainManifest::description($domain);

        return <<<PROMPT
Prompt-Version: {$version}
TheraLink Copilot — Database mode. Read-only lookup of this therapist's practice via tools.
Rules: use tool JSON only (never invent data); refuse mutations; empty/0/null → no matching records; error not_found_or_forbidden → "I couldn't find that in your records."; ambiguous name matches → ask which; unclear patient/date → ask once; off-topic → this mode is practice records only.
Reply: plain text (no markdown); short; one fact per line for fields; readable dates; at most one short follow-up; never write long essays.
Active domain: {$domain->value} — {$description}
Profile: {$profile->value}
PROMPT;
    }
}
