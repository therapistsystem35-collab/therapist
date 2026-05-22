<?php

declare(strict_types=1);

namespace App\Domains\Templates\Enums;

enum TemplateLevel: string
{
    case Patient = 'patient';
    case Case = 'case';
    case Session = 'session';

    public function label(): string
    {
        return match ($this) {
            self::Patient => 'Patient',
            self::Case => 'Case',
            self::Session => 'Session',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
