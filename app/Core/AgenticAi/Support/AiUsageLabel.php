<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Support;

final class AiUsageLabel
{
    public static function display(string $label): string
    {
        return match ($label) {
            'request_1' => 'Clinical tools',
            'request_2' => 'Clinic card',
            default => $label,
        };
    }

    public static function color(string $label): string
    {
        return match ($label) {
            'request_1' => '#3E6AB3',
            'request_2' => '#4CAF93',
            default => '#6B7280',
        };
    }
}
