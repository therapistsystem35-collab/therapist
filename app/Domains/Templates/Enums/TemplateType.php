<?php

declare(strict_types=1);

namespace App\Domains\Templates\Enums;

enum TemplateType: string
{
    case System = 'system';
    case Custom = 'custom';

    public function label(): string
    {
        return match ($this) {
            self::System => 'System',
            self::Custom => 'Custom',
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
