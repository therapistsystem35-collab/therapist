<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Enums;

/**
 * Who initiated a template refusal (Phase D analytics).
 */
enum RejectCapabilitySource: string
{
    case Orchestrator = 'orchestrator';
    case Database = 'database';
    case Medical = 'medical';
    case UiHelp = 'ui_help';
}
