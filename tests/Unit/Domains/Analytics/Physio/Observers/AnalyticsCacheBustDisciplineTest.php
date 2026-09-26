<?php

declare(strict_types=1);

use App\Domains\Analytics\Physio\Repositories\AnalyticsRepository;
use App\Domains\Appointments\Actions\CloseAppointmentAtEndTimeAction;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Services\AppointmentService;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;

function analyticsCacheObserverTherapist(): TherapistProfile
{
    $user = User::factory()->therapist()->create();

    return TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
}

it('does not bump analytics version on patient pin updates', function (): void {
    $therapist = analyticsCacheObserverTherapist();
    $patient = Patient::factory()->create(['therapist_id' => $therapist->user_id]);

    AnalyticsRepository::bustAnalyticsCache((int) $therapist->user_id);
    $before = (int) Cache::get(AnalyticsRepository::cacheVersionKey((int) $therapist->user_id), 0);

    $patient->forceFill(['is_pinned' => true, 'pinned_position' => 1])->save();

    expect((int) Cache::get(AnalyticsRepository::cacheVersionKey((int) $therapist->user_id), 0))->toBe($before);
});

it('does not bump analytics version on injury notes-only updates', function (): void {
    $therapist = analyticsCacheObserverTherapist();
    $patient = Patient::factory()->create(['therapist_id' => $therapist->user_id]);
    $injury = Injury::factory()->forPatient($patient)->create(['notes' => 'Before']);

    AnalyticsRepository::bustAnalyticsCache((int) $therapist->user_id);
    $before = (int) Cache::get(AnalyticsRepository::cacheVersionKey((int) $therapist->user_id), 0);

    $injury->forceFill(['notes' => 'After notes only'])->save();

    expect((int) Cache::get(AnalyticsRepository::cacheVersionKey((int) $therapist->user_id), 0))->toBe($before);
});

it('bumps analytics version when injury status changes', function (): void {
    $therapist = analyticsCacheObserverTherapist();
    $patient = Patient::factory()->create(['therapist_id' => $therapist->user_id]);
    $injury = Injury::factory()->forPatient($patient)->create(['status' => 'active']);

    AnalyticsRepository::bustAnalyticsCache((int) $therapist->user_id);
    $before = (int) Cache::get(AnalyticsRepository::cacheVersionKey((int) $therapist->user_id), 0);

    $injury->forceFill(['status' => 'closed', 'end_date' => now()])->save();

    expect((int) Cache::get(AnalyticsRepository::cacheVersionKey((int) $therapist->user_id), 0))
        ->toBeGreaterThan($before);
});

it('does not bump analytics version on workout session writes but clears inactive cache', function (): void {
    $therapist = analyticsCacheObserverTherapist();
    $patient = Patient::factory()->create(['therapist_id' => $therapist->user_id]);
    $injury = Injury::factory()->forPatient($patient)->create();

    AnalyticsRepository::bustAnalyticsCache((int) $therapist->user_id);
    $versionBefore = (int) Cache::get(AnalyticsRepository::cacheVersionKey((int) $therapist->user_id), 0);

    $inactiveKey = AnalyticsRepository::inactivePatientsCacheKey((int) $therapist->user_id);
    Cache::put($inactiveKey, ['rows' => []], 300);

    WorkoutSession::factory()->create([
        'injury_id' => $injury->id,
        'therapist_id' => $therapist->user_id,
    ]);

    expect((int) Cache::get(AnalyticsRepository::cacheVersionKey((int) $therapist->user_id), 0))->toBe($versionBefore)
        ->and(Cache::has($inactiveKey))->toBeFalse();
});

it('clears inactive patients cache when an appointment is saved', function (): void {
    $therapist = analyticsCacheObserverTherapist();
    $patient = Patient::factory()->create(['therapist_id' => $therapist->user_id]);

    $inactiveKey = AnalyticsRepository::inactivePatientsCacheKey((int) $therapist->user_id);
    Cache::put($inactiveKey, ['rows' => []], 300);

    AppointmentSchedule::factory()->create([
        'therapist_id' => $therapist->user_id,
        'patient_id' => $patient->id,
    ]);

    expect(Cache::has($inactiveKey))->toBeFalse();
});

/*
 * Status transitions and hard deletes used to be query-builder writes that
 * fired no model events, leaving both analytics caches stale until TTL.
 * Each path must bump the versioned metric key AND drop the inactive list.
 */
it('invalidates both analytics caches on every status and delete path', function (
    string $startStatus,
    Closure $mutate,
): void {
    Queue::fake();

    $therapist = analyticsCacheObserverTherapist();
    $therapistId = (int) $therapist->user_id;
    $patient = Patient::factory()->create(['therapist_id' => $therapistId]);

    $appointment = AppointmentSchedule::factory()->create([
        'therapist_id' => $therapistId,
        'patient_id' => $patient->id,
        'date' => now()->addDays(3)->toDateString(),
        'time' => '10:00:00',
        'duration' => 45,
        'status' => $startStatus,
        'close_job_id' => 'close-job-1',
    ]);

    // Baseline after the create event (which busts on its own).
    AnalyticsRepository::bustAnalyticsCache($therapistId);
    $versionBefore = (int) Cache::get(AnalyticsRepository::cacheVersionKey($therapistId), 0);
    $inactiveKey = AnalyticsRepository::inactivePatientsCacheKey($therapistId);
    Cache::put($inactiveKey, ['patients' => [], 'flagged_count' => 0], 300);

    $mutate($appointment, $therapistId);

    expect((int) Cache::get(AnalyticsRepository::cacheVersionKey($therapistId), 0))
        ->toBeGreaterThan($versionBefore)
        ->and(Cache::has($inactiveKey))->toBeFalse();
})->with([
    'complete' => [
        AppointmentStatus::Scheduled->value,
        fn (AppointmentSchedule $a, int $t) => app(AppointmentService::class)->complete($a->id, $t),
    ],
    'cancel' => [
        AppointmentStatus::Scheduled->value,
        fn (AppointmentSchedule $a, int $t) => app(AppointmentService::class)->cancel($a->id, $t),
    ],
    'markNoShow' => [
        AppointmentStatus::Scheduled->value,
        fn (AppointmentSchedule $a, int $t) => app(AppointmentService::class)->markNoShow($a->id, $t),
    ],
    'confirm' => [
        AppointmentStatus::Cancelled->value,
        fn (AppointmentSchedule $a, int $t) => app(AppointmentService::class)->confirm($a->id, $t),
    ],
    'revertToScheduled' => [
        AppointmentStatus::Missed->value,
        fn (AppointmentSchedule $a, int $t) => app(AppointmentService::class)->revertToScheduled($a->id, $t),
    ],
    'auto-close' => [
        AppointmentStatus::Scheduled->value,
        fn (AppointmentSchedule $a, int $t) => app(CloseAppointmentAtEndTimeAction::class)->execute($a->id, 'close-job-1'),
    ],
    'hard delete' => [
        AppointmentStatus::Completed->value,
        fn (AppointmentSchedule $a, int $t) => app(AppointmentService::class)->delete($a->id, $t),
    ],
]);

it('persists the status change when routed through the model', function (): void {
    Queue::fake();

    $therapist = analyticsCacheObserverTherapist();
    $patient = Patient::factory()->create(['therapist_id' => $therapist->user_id]);
    $appointment = AppointmentSchedule::factory()->create([
        'therapist_id' => $therapist->user_id,
        'patient_id' => $patient->id,
        'status' => AppointmentStatus::Scheduled->value,
    ]);

    app(AppointmentService::class)->markNoShow($appointment->id, (int) $therapist->user_id);
    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Missed);

    app(AppointmentService::class)->delete($appointment->id, (int) $therapist->user_id);
    expect(AppointmentSchedule::query()->whereKey($appointment->id)->exists())->toBeFalse();
});
