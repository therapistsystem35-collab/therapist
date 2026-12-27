<?php

declare(strict_types=1);

use App\Core\Analytics\Support\AnalyticsPeriodResolver;
use App\Domains\Analytics\Admin\Actions\CaptureAdminAnalyticsDailySnapshotAction;
use App\Domains\Analytics\Admin\Models\AdminAnalyticsDailySnapshot;
use App\Domains\Analytics\Admin\Repositories\AdminAnalyticsSnapshotRepository;
use App\Domains\Analytics\Admin\Services\AdminAnalyticsService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;

require_once __DIR__.'/../../../Support/admin-analytics-fixtures.php';

afterEach(fn () => Carbon::setTestNow());

it('upserts the same therapist and date idempotently', function (): void {
    aaFreezeNow('2026-10-03 00:10:00');
    aaTherapist(['payment' => 'real']);
    $date = CarbonImmutable::parse('2026-10-02', 'Asia/Beirut');
    $action = app(CaptureAdminAnalyticsDailySnapshotAction::class);

    expect($action->execute($date))->toBe(1)
        ->and($action->execute($date))->toBe(1)
        ->and(AdminAnalyticsDailySnapshot::query()->count())->toBe(1);

    $snapshot = AdminAnalyticsDailySnapshot::query()->firstOrFail();
    expect($snapshot->active)->toBeTrue()
        ->and($snapshot->paying)->toBeTrue()
        ->and($snapshot->state_captured)->toBeTrue()
        ->and($snapshot->snapshot_date->toDateString())->toBe('2026-10-02');
});

it('evaluates subscription state at the end of the snapshot day, not when the job runs (T2)', function (): void {
    aaFreezeNow('2026-10-03 00:10:00'); // the job runs ten minutes after the day ended
    [$endsAfterMidnight] = aaTherapist(['ends' => Carbon::parse('2026-10-03 00:05:00', 'Asia/Beirut')]);
    [$endedBeforeMidnight] = aaTherapist(['ends' => Carbon::parse('2026-10-02 23:30:00', 'Asia/Beirut')]);

    app(CaptureAdminAnalyticsDailySnapshotAction::class)->execute(CarbonImmutable::parse('2026-10-02', 'Asia/Beirut'));

    $rows = AdminAnalyticsDailySnapshot::query()->get()->keyBy('therapist_id');

    // Both are expired when the job runs at 00:10 on the 3rd. The first ends at 00:05 on the 3rd, after the day
    // ended, so it was subscribed for the 2nd. The second ended at 23:30 on the 2nd, so it was not.
    expect($rows[$endsAfterMidnight->id]->active)->toBeTrue()
        ->and($rows[$endsAfterMidnight->id]->expiring_7)->toBeTrue()
        ->and($rows[$endedBeforeMidnight->id]->active)->toBeFalse()
        ->and($rows[$endedBeforeMidnight->id]->in_grace)->toBeTrue();
});

it('captures sessions, patients and revenue for the Beirut day only', function (): void {
    aaFreezeNow('2026-10-03 00:10:00');
    [$t] = aaTherapist(['payment' => 'real', 'paid_at' => Carbon::parse('2026-10-02 10:00:00', 'Asia/Beirut')]);
    aaPatient($t, Carbon::parse('2026-10-02 09:00:00', 'Asia/Beirut'));
    aaPatient($t, Carbon::parse('2026-10-01 09:00:00', 'Asia/Beirut'));
    aaAppointment($t, '2026-10-02', status: 'completed', source: 'therapist');
    aaAppointment($t, '2026-10-02', status: 'completed', source: 'system');
    aaAppointment($t, '2026-10-02', status: 'cancelled');

    app(CaptureAdminAnalyticsDailySnapshotAction::class)->execute(CarbonImmutable::parse('2026-10-02', 'Asia/Beirut'));

    $row = AdminAnalyticsDailySnapshot::query()->firstOrFail();

    expect($row->sessions_confirmed)->toBe(1)
        ->and($row->sessions_auto)->toBe(1)
        ->and($row->sessions_cancelled)->toBe(1)
        ->and($row->new_patients)->toBe(1)
        ->and($row->revenue_by_currency)->toBe(['USD' => '50.00']);
});

it('events-only capture never touches state columns and marks new rows as state not captured', function (): void {
    aaFreezeNow('2026-10-03 00:10:00');
    aaTherapist(['payment' => 'real']);
    $action = app(CaptureAdminAnalyticsDailySnapshotAction::class);

    $action->execute(CarbonImmutable::parse('2026-10-02', 'Asia/Beirut'));
    $action->execute(CarbonImmutable::parse('2026-10-02', 'Asia/Beirut'), eventsOnly: true);
    $action->execute(CarbonImmutable::parse('2026-09-30', 'Asia/Beirut'), eventsOnly: true);

    $captured = AdminAnalyticsDailySnapshot::query()->whereDate('snapshot_date', '2026-10-02')->firstOrFail();
    $backfilled = AdminAnalyticsDailySnapshot::query()->whereDate('snapshot_date', '2026-09-30')->firstOrFail();

    expect($captured->active)->toBeTrue()
        ->and($captured->state_captured)->toBeTrue()
        ->and($backfilled->active)->toBeFalse()
        ->and($backfilled->state_captured)->toBeFalse();

    $period = app(AdminAnalyticsService::class)->buildFilter('30_days');
    $repository = app(AdminAnalyticsSnapshotRepository::class);

    expect($repository->stateTotalsOn('2026-10-02', $period)['active'])->toBe(1)
        ->and($repository->stateTotalsOn('2026-09-30', $period))->toBeNull();
});

it('backfill dry run writes nothing and a real run writes event rows only', function (): void {
    aaFreezeNow('2026-10-03 00:10:00');
    aaTherapist();

    $this->artisan('theralink:backfill-admin-analytics-snapshots', ['--from' => '2026-10-01', '--to' => '2026-10-02', '--dry-run' => true])
        ->expectsOutputToContain('Would backfill 2 day(s), 2 therapist row(s).')
        ->assertSuccessful();

    expect(AdminAnalyticsDailySnapshot::query()->count())->toBe(0);

    $this->artisan('theralink:backfill-admin-analytics-snapshots', ['--from' => '2026-10-01', '--to' => '2026-10-02'])
        ->assertSuccessful();

    expect(AdminAnalyticsDailySnapshot::query()->count())->toBe(2)
        ->and(AdminAnalyticsDailySnapshot::query()->where('state_captured', true)->count())->toBe(0);

    $this->artisan('theralink:backfill-admin-analytics-snapshots')->assertExitCode(2);
});

it('is scheduled nightly at ten past midnight in Beirut', function (): void {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($e): bool => str_contains((string) $e->command, 'theralink:capture-admin-analytics-snapshot'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('10 0 * * *')
        ->and((string) $event->timezone)->toBe(AnalyticsPeriodResolver::PLATFORM_TIMEZONE);
});
