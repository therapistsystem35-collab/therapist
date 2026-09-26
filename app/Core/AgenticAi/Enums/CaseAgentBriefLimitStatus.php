<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Enums;

enum CaseAgentBriefLimitStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Inactive => 'Inactive',
        };
    }
}
