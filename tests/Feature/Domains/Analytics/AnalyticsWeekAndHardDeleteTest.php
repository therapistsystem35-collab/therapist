<?php

declare(strict_types=1);

use App\Core\Export\ResolvesPeriodDateRange;
use App\Domains\Analytics\Physio\Repositories\AnalyticsRepository;
use App\Domains\Appointments\Actions\GetTherapistAppointmentStatsAction;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Patients\Actions\Admin\HardDeletePatientAction;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

afterEach(function (): void {
    Carbon::setTestNow();
});

it('resolves the current week as Monday to Sunday, including on a Sunday', function (): void {
    Carbon::setTestNow('2026-06-21 15:00:00'); // Sunday

    [$from, $to] = ResolvesPeriodDateRange::currentWeek();

    expect($from->toDateTimeString())->toBe('2026-06-15 00:00:00')
        ->and($to->toDateTimeString())->toBe('2026-06-21 23:59:59')
        ->and(ResolvesPeriodDateRange::resolve('weekly', '', '')[0]->toDateString())->toBe('2026-06-15');
});

it('counts appointment stat cards over the Monday to Sunday week', function (): void {
    Carbon::setTestNow('2026-06-21 08:00:00'); // Sunday

    $therapist = User::factory()->therapist()->create();
    $patient = Patient::factory()->create(['therapist_id' => $therapist->id]);
    $book = static fn (string $date, string $status) => AppointmentSchedule::factory()->create([
        'therapist_id' => $therapist->id,
        'patient_id' => $patient->id,
        'date' => $date,
        'time' => '18:00:00',
        'status' => $status,
    ]);

    $book('2026-06-14', 'missed');     // previous Sunday — last week now
    $book('2026-06-15', 'missed');     // Monday — this week
    $book('2026-06-21', 'scheduled');  // today (Sunday)
    $book('2026-06-22', 'scheduled');  // next Monday — next week

    $stats = app(GetTherapistAppointmentStatsAction::class);

    expect($stats->missedWeekCount((int) $therapist->id))->toBe(1)
        ->and($stats->remainingWeekCount((int) $therapist->id))->toBe(1);
});

it('drops every affected therapist analytics cache when a patient is hard-deleted', function (): void {
    $admin = User::factory()->admin()->create();
    $therapistA = makeTherapistProfile();
    $therapistB = makeTherapistProfile();
    $patient = makePatient((int) $therapistA->user_id);
    Patient::factory()->create(['user_id' => $patient->user_id, 'therapist_id' => $therapistB->user_id]);

    $versions = [];
    foreach ([(int) $therapistA->user_id, (int) $therapistB->user_id] as $therapistId) {
        AnalyticsRepository::bustAnalyticsCache($therapistId);
        $versions[$therapistId] = (int) Cache::get(AnalyticsRepository::cacheVersionKey($therapistId), 0);
        Cache::put(AnalyticsRepository::unbookedPatientsCacheKey($therapistId), ['patients' => []], 300);
        Cache::put(AnalyticsRepository::pendingFollowUpsCacheKey($therapistId), [], 300);
    }

    $this->actingAs($admin);
    app(HardDeletePatientAction::class)->execute($patient->id, (int) $admin->id);

    foreach ($versions as $therapistId => $before) {
        expect((int) Cache::get(AnalyticsRepository::cacheVersionKey($therapistId), 0))->toBeGreaterThan($before)
            ->and(Cache::has(AnalyticsRepository::unbookedPatientsCacheKey($therapistId)))->toBeFalse()
            ->and(Cache::has(AnalyticsRepository::pendingFollowUpsCacheKey($therapistId)))->toBeFalse();
    }
});
