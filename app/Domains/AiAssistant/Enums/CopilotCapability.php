<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Enums;

enum CopilotCapability: string
{
    case Database = 'database';
    case UiHelp = 'ui_help';
    case Medical = 'medical';
    case Reject = 'reject';

    public static function tryFromRouterValue(string $value): ?self
    {
        $normalized = strtolower(trim($value));

        return self::tryFrom($normalized);
    }
}
