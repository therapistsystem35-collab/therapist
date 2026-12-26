<?php

declare(strict_types=1);

namespace App\Domains\CompanyExpenses\Support;

use App\Core\Support\CustomDateRange;

/**
 * Period pills for company expenses. Custom From/To is CustomDateRange.
 */
final class CompanyExpenseDateWindow
{
    /**
     * @return array{0: string, 1: ?string, 2: ?string}
     */
    public static function bounds(string $preset, string $from = '', string $to = ''): array
    {
        $preset = self::normalize($preset);
        $today = now()->toDateString();

        return match ($preset) {
            'last_7' => [$preset, now()->subDays(6)->toDateString(), $today],
            'last_30' => [$preset, now()->subDays(29)->toDateString(), $today],
            'last_90' => [$preset, now()->subDays(89)->toDateString(), $today],
            'custom' => ['custom', ...CustomDateRange::optionalPair($from, $to)],
            default => ['all', null, null],
        };
    }

    /**
     * @return array{0: string, 1: ?string, 2: ?string}
     */
    public static function resolve(string $preset, string $from = '', string $to = ''): array
    {
        $preset = self::normalize($preset);

        if ($preset !== 'custom') {
            return self::bounds($preset);
        }

        [$from, $to] = CustomDateRange::requirePair($from, $to);

        return ['custom', $from === '' ? null : $from, $to === '' ? null : $to];
    }

    private static function normalize(string $preset): string
    {
        return in_array($preset, ['all', 'last_7', 'last_30', 'last_90', 'custom'], true) ? $preset : 'all';
    }
}
