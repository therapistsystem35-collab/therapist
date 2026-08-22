<?php

declare(strict_types=1);

namespace App\Domains\WaitingList\Support;

use Carbon\CarbonImmutable;

final class WaitingListVisibility
{
    public static function isOpen(?CarbonImmutable $now = null): bool
    {
        $now ??= CarbonImmutable::now(config('app.timezone'));
        $hideFrom = CarbonImmutable::parse(
            (string) config('waiting_list.hide_from', '2026-09-01'),
            config('app.timezone'),
        )->startOfDay();

        return $now->lt($hideFrom);
    }
}
