<?php

declare(strict_types=1);

use App\Domains\Analytics\Admin\Interface\Repositories\IAdminPatientAnalyticsRepository;
use App\Domains\Analytics\Admin\Services\AdminAnalyticsService;
use App\Domains\Patients\Models\Patient;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../../../../Support/admin-analytics-fixtures.php';

afterEach(fn () => Carbon::setTestNow());

// "Now" is 2026-10-03 12:00 Beirut, so the 7_days window is [2026-09-27 00:00, 2026-10-04 00:00) Beirut.
// created_at is stored as Beirut wall-clock time (timestamp without time zone, app timezone Asia/Beirut).
it('counts a patient row only inside the Beirut window (T1)', function (string $local, int $expected): void {
    aaFreezeNow('2026-10-03 12:00:00');

    [$therapist] = aaTherapist();
    Patient::factory()->create([
        'therapist_id' => $therapist->id,
        'created_at' => Carbon::parse($local, 'Asia/Beirut'),
    ]);

    $period = app(AdminAnalyticsService::class)->buildFilter('7_days', therapistId: $therapist->id);

    expect(app(IAdminPatientAnalyticsRepository::class)->newAccountsCount($period))->toBe($expected);
})->with([
    'day before window, 23:30' => ['2026-09-26 23:30:00', 0],
    'first day of window, 00:30' => ['2026-09-27 00:30:00', 1],
    'last day of window, 23:30' => ['2026-10-03 23:30:00', 1],
    'day after window, 00:30' => ['2026-10-04 00:30:00', 0],
]);

it('counts a row in the previous window by wall-clock time', function (): void {
    aaFreezeNow('2026-10-03 12:00:00');

    [$therapist] = aaTherapist();
    Patient::factory()->create(['therapist_id' => $therapist->id, 'created_at' => Carbon::parse('2026-09-26 23:30:00', 'Asia/Beirut')]);

    $period = app(AdminAnalyticsService::class)->buildFilter('7_days', therapistId: $therapist->id);
    $repository = app(IAdminPatientAnalyticsRepository::class);

    expect($repository->newAccountsCount($period))->toBe(0)
        ->and($repository->newAccountsCount($period, previous: true))->toBe(1);
});

it('stores timestamps as timezone-less wall-clock columns', function (): void {
    $types = DB::table('information_schema.columns')
        ->where('column_name', 'created_at')
        ->whereIn('table_name', ['patients', 'payments', 'audit_logs'])
        ->pluck('data_type', 'table_name')->all();

    expect($types)->toEqual([
        'patients' => 'timestamp without time zone',
        'audit_logs' => 'timestamp without time zone',
        'payments' => 'timestamp without time zone',
    ]);
});
