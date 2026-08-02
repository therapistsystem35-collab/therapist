<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Enums;

enum ToolDomain: string
{
    case Patients = 'patients';
    case Appointments = 'appointments';
    case Sessions = 'sessions';
    case Exercises = 'exercises';
    case Statistics = 'statistics';
    case Reports = 'reports';
    case Account = 'account';
    case General = 'general';

    public static function tryFromRouterValue(string $value): ?self
    {
        $normalized = strtolower(trim($value));

        return self::tryFrom($normalized);
    }
}
