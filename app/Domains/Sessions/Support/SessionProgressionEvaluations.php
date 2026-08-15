<?php

declare(strict_types=1);

namespace App\Domains\Sessions\Support;

final class SessionProgressionEvaluations
{
    /**
     * Built-in progression evaluation options for session forms.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return [
            'Improving',
            'Stable',
            'Worsening',
            'Fluctuating',
            'Plateaued',
            'Excellent progress',
            'Slow progress',
            'No change',
            'Not assessed',
        ];
    }

    /**
     * Options for a select, including a legacy free-text value when editing.
     *
     * @return list<string>
     */
    public static function optionsFor(?string $current): array
    {
        $values = self::values();
        $trimmed = is_string($current) ? trim($current) : '';

        if ($trimmed === '' || in_array($trimmed, $values, true)) {
            return $values;
        }

        return array_values(array_merge([$trimmed], $values));
    }
}
