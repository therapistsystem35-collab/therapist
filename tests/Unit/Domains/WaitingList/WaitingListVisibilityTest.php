<?php

declare(strict_types=1);

use App\Domains\WaitingList\Support\WaitingListVisibility;
use Carbon\CarbonImmutable;

it('is open before the configured hide_from date', function (): void {
    config()->set('waiting_list.hide_from', '2026-09-01');

    expect(WaitingListVisibility::isOpen(
        CarbonImmutable::parse('2026-08-31 23:59:59', config('app.timezone')),
    ))->toBeTrue();
});

it('is closed on the configured hide_from date', function (): void {
    config()->set('waiting_list.hide_from', '2026-09-01');

    expect(WaitingListVisibility::isOpen(
        CarbonImmutable::parse('2026-09-01 00:00:00', config('app.timezone')),
    ))->toBeFalse();
});
