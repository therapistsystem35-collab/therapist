<?php

declare(strict_types=1);

use App\Domains\Therapists\Support\TherapistUsageTrendBuilder;
use Illuminate\Support\Carbon;

it('fills missing days with zero in daily usage series', function (): void {
    $from = Carbon::parse('2026-04-01');
    $to = Carbon::parse('2026-04-03');

    $series = TherapistUsageTrendBuilder::fillDailySeries($from, $to, [
        '2026-04-02' => 2,
    ]);

    expect($series)->toHaveCount(3)
        ->and($series[0])->toMatchArray([
            'date' => '2026-04-01',
            'label' => 'Apr 01',
            'value' => 0.0,
        ])
        ->and($series[1]['value'])->toBe(2.0)
        ->and($series[2]['value'])->toBe(0.0);
});

it('builds empty trends with the requested number of days', function (): void {
    $trends = TherapistUsageTrendBuilder::emptyTrends(30);

    expect($trends['patients']['has_data'])->toBeFalse()
        ->and($trends['storage']['has_data'])->toBeFalse()
        ->and($trends['patients']['labels'])->toHaveCount(30)
        ->and($trends['patients']['values'])->toHaveCount(30)
        ->and($trends['from'])->toBe(Carbon::today()->subDays(29)->toDateString())
        ->and($trends['to'])->toBe(Carbon::today()->toDateString());
});

it('detects when a usage series has activity', function (): void {
    $empty = TherapistUsageTrendBuilder::seriesHasData([
        ['date' => '2026-04-01', 'label' => 'Apr 01', 'value' => 0.0],
    ]);

    $withData = TherapistUsageTrendBuilder::seriesHasData([
        ['date' => '2026-04-01', 'label' => 'Apr 01', 'value' => 1.0],
    ]);

    expect($empty)->toBeFalse()
        ->and($withData)->toBeTrue();
});
