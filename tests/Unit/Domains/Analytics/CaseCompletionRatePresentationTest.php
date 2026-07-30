<?php

declare(strict_types=1);

use App\Domains\Analytics\DTO\AnalyticsFilterData;
use App\Domains\Analytics\Interface\Repositories\IAnalyticsRepository;
use App\Domains\Analytics\Services\AnalyticsService;
use App\Domains\Appointments\Interface\Repositories\IAppointmentRepository;
use App\Domains\Patients\Interface\Repositories\IPatientRepository;
use Carbon\Carbon;

it('leads case completion presentation with rate and contextual trend vs previous month', function (): void {
    $repository = Mockery::mock(IAnalyticsRepository::class);
    $repository->shouldReceive('getCaseCompletionRate')
        ->once()
        ->andReturn([
            'closed_this_period' => 2,
            'total_active' => 13,
            'caseload_in_period' => 17,
            'previous_closed' => 1,
        ]);

    $service = new AnalyticsService(
        $repository,
        Mockery::mock(IPatientRepository::class),
        Mockery::mock(IAppointmentRepository::class),
    );

    $result = $service->getCaseCompletionRate(new AnalyticsFilterData(
        therapistId: 1,
        from: Carbon::parse('2026-07-01'),
        to: Carbon::parse('2026-07-31'),
    ));

    expect($result['rate'])->toBe(11.8)
        ->and($result['closed_this_period'])->toBe(2)
        ->and($result['caseload_in_period'])->toBe(17)
        ->and($result['total_active'])->toBe(13)
        ->and($result['period_range'])->toBe('Jul 1 – Jul 31, 2026')
        ->and($result['trend'])->toBe(1)
        ->and($result['trend_label'])->toBe('+1')
        ->and($result['trend_comparison_label'])->toBe('last month')
        ->and($result['trend_display'])->toBe('+1 vs last month')
        ->and($result['trend_positive'])->toBeTrue()
        ->and($result['trend_negative'])->toBeFalse();
});

it('labels weekly and yearly comparison windows for the case completion trend', function (string $from, string $to, string $label): void {
    $repository = Mockery::mock(IAnalyticsRepository::class);
    $repository->shouldReceive('getCaseCompletionRate')
        ->once()
        ->andReturn([
            'closed_this_period' => 0,
            'total_active' => 0,
            'caseload_in_period' => 0,
            'previous_closed' => 0,
        ]);

    $service = new AnalyticsService(
        $repository,
        Mockery::mock(IPatientRepository::class),
        Mockery::mock(IAppointmentRepository::class),
    );

    $result = $service->getCaseCompletionRate(new AnalyticsFilterData(
        therapistId: 1,
        from: Carbon::parse($from),
        to: Carbon::parse($to),
    ));

    expect($result['trend_comparison_label'])->toBe($label)
        ->and($result['trend_display'])->toBe('0 vs '.$label);
})->with([
    'week' => ['2026-07-20', '2026-07-26', 'last week'],
    'year' => ['2026-01-01', '2026-12-31', 'last year'],
]);
