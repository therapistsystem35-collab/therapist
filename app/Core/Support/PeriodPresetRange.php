<?php

declare(strict_types=1);

namespace App\Core\Support;

use Carbon\CarbonImmutable;

/**
 * The period pills shared by the message log pages (today, 7, 30 and 90 days, all, custom), as
 * a from/to pair of whole days in the zone of $now. The admin pages pass the app zone, the
 * therapist pages the practice zone. `from` is null for All. An unknown preset, or a custom one
 * without both dates, is the 7 days default.
 */
final class PeriodPresetRange
{
    public const array PRESETS = ['today' => 'Today', '7d' => '7 days', '30d' => '30 days', '90d' => '90 days', 'all' => 'All'];

    public const string CUSTOM = 'custom';

    public const string DEFAULT = '7d';

    /**
     * @return array{0: CarbonImmutable|null, 1: CarbonImmutable}
     */
    public static function range(string $preset, CarbonImmutable $now, string $from = '', string $to = ''): array
    {
        $zone = $now->getTimezone();

        if ($preset === self::CUSTOM && $from !== '' && $to !== '') {
            return [CarbonImmutable::parse($from, $zone)->startOfDay(), CarbonImmutable::parse($to, $zone)->endOfDay()];
        }

        return match ($preset) {
            'today' => [$now->startOfDay(), $now->endOfDay()],
            '30d' => [$now->subDays(29)->startOfDay(), $now->endOfDay()],
            '90d' => [$now->subDays(89)->startOfDay(), $now->endOfDay()],
            'all' => [null, $now->endOfDay()],
            default => [$now->subDays(6)->startOfDay(), $now->endOfDay()],
        };
    }
}
