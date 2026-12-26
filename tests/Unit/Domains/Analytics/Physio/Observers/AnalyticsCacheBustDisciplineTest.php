<?php

declare(strict_types=1);

use App\Domains\Analytics\Physio\Repositories\AnalyticsRepository;
use App\Domains\Appointments\Actions\CloseAppointmentAtEndTimeAction;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Services\AppointmentService;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\SessionExercise;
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

/*
 * Session writes used to skip the version bump on purpose. They no longer can:
 * exercise library usage and the pain-change panel are versioned period
 * metrics read from session data, so a therapist who saved a session was shown
 * pre-save numbers until the TTL expired.
 */
it('bumps analytics version on workout session writes and clears the mid-treatment list', function (): void {
    $therapist = analyticsCacheObserverTherapist();
    $patient = Patient::factory()->create(['therapist_id' => $therapist->user_id]);
    $injury = Injury::factory()->forPatient($patient)->create();

    AnalyticsRepository::bustAnalyticsCache((int) $therapist->user_id);
    $versionBefore = (int) Cache::get(AnalyticsRepository::cacheVersionKey((int) $therapist->user_id), 0);

    $unbookedKey = AnalyticsRepository::unbookedPatientsCacheKey((int) $therapist->user_id);
    $pendingKey = AnalyticsRepository::pendingFollowUpsCacheKey((int) $therapist->user_id);
    Cache::put($unbookedKey, ['rows' => []], 300);
    Cache::put($pendingKey, [], 300);

    $session = WorkoutSession::factory()->create([
        'injury_id' => $injury->id,
        'therapist_id' => $therapist->user_id,
    ]);

    expect((int) Cache::get(AnalyticsRepository::cacheVersionKey((int) $therapist->user_id), 0))
        ->toBeGreaterThan($versionBefore)
        ->and(Cache::has($unbookedKey))->toBeFalse()
        ->and(Cache::has($pendingKey))->toBeFalse();

    // Updating and deleting a session must invalidate too, not only creating one.
    $afterCreate = (int) Cache::get(AnalyticsRepository::cacheVersionKey((int) $therapist->user_id), 0);
    // Always change the value: a no-op save fires no `updated` event, so a
    // hardcoded value the factory may already have drawn makes this flaky.
    $session->forceFill(['pain_level_after' => ((int) $session->pain_level_after + 1) % 11])->save();
    $afterUpdate = (int) Cache::get(AnalyticsRepository::cacheVersionKey((int) $therapist->user_id), 0);
    expect($afterUpdate)->toBeGreaterThan($afterCreate);

    $session->delete();
    expect((int) Cache::get(AnalyticsRepository::cacheVersionKey((int) $therapist->user_id), 0))
        ->toBeGreaterThan($afterUpdate);
});

/*
 * The session_exercise pivot carries no therapist_id, so the observer resolves
 * ownership through the parent session. Without it, "Exercise library usage"
 * served pre-prescription rows for up to ANALYTICS_TTL_SECONDS.
 */
it('bumps analytics version when an exercise is prescribed, edited or removed', function (): void {
    $therapist = analyticsCacheObserverTherapist();
    $patient = Patient::factory()->create(['therapist_id' => $therapist->user_id]);
    $injury = Injury::factory()->forPatient($patient)->create();
    $session = WorkoutSession::factory()->create([
        'injury_id' => $injury->id,
        'therapist_id' => $therapist->user_id,
    ]);
    $versionKey = AnalyticsRepository::cacheVersionKey((int) $therapist->user_id);

    AnalyticsRepository::bustAnalyticsCache((int) $therapist->user_id);
    $beforeCreate = (int) Cache::get($versionKey, 0);

    // SessionExerciseFactory creates the exercise row itself.
    $sessionExercise = SessionExercise::factory()->create(['session_id' => $session->id]);

    $afterCreate = (int) Cache::get($versionKey, 0);
    expect($afterCreate)->toBeGreaterThan($beforeCreate);

    // The factory draws sets from 2..5; write a value that always differs so
    // the save is never a no-op (which would fire no `updated` event).
    $sessionExercise->forceFill(['sets' => (int) $sessionExercise->sets + 10])->save();
    $afterUpdate = (int) Cache::get($versionKey, 0);
    expect($afterUpdate)->toBeGreaterThan($afterCreate);

    $sessionExercise->delete();
    expect((int) Cache::get($versionKey, 0))->toBeGreaterThan($afterUpdate);
});

it('clears the mid-treatment list cache when an appointment is saved', function (): void {
    $therapist = analyticsCacheObserverTherapist();
    $patient = Patient::factory()->create(['therapist_id' => $therapist->user_id]);

    $unbookedKey = AnalyticsRepository::unbookedPatientsCacheKey((int) $therapist->user_id);
    $pendingKey = AnalyticsRepository::pendingFollowUpsCacheKey((int) $therapist->user_id);
    Cache::put($unbookedKey, ['rows' => []], 300);
    Cache::put($pendingKey, [], 300);

    AppointmentSchedule::factory()->create([
        'therapist_id' => $therapist->user_id,
        'patient_id' => $patient->id,
    ]);

    expect(Cache::has($unbookedKey))->toBeFalse()
        ->and(Cache::has($pendingKey))->toBeFalse();
});

/*
 * Status transitions and hard deletes used to be query-builder writes that
 * fired no model events, leaving both analytics caches stale until TTL.
 * Each path must bump the versioned metric key AND drop the inactive list.
 */
it('invalidates both analytics caches on every status and delete path', function (
    string $startStatus,
    Closure $mutate,
    int $days = 3,
): void {
    Queue::fake();

    $therapist = analyticsCacheObserverTherapist();
    $therapistId = (int) $therapist->user_id;
    $patient = Patient::factory()->create(['therapist_id' => $therapistId]);

    $appointment = AppointmentSchedule::factory()->create([
        'therapist_id' => $therapistId,
        'patient_id' => $patient->id,
        'date' => now()->addDays($days)->toDateString(),
        'time' => '10:00:00',
        'duration' => 45,
        'status' => $startStatus,
        'close_job_id' => 'close-job-1',
    ]);

    // Baseline after the create event (which busts on its own).
    AnalyticsRepository::bustAnalyticsCache($therapistId);
    $versionBefore = (int) Cache::get(AnalyticsRepository::cacheVersionKey($therapistId), 0);
    $unbookedKey = AnalyticsRepository::unbookedPatientsCacheKey($therapistId);
    $pendingKey = AnalyticsRepository::pendingFollowUpsCacheKey($therapistId);
    Cache::put($unbookedKey, ['patients' => [], 'flagged_count' => 0], 300);
    Cache::put($pendingKey, [], 300);

    $mutate($appointment, $therapistId);

    expect((int) Cache::get(AnalyticsRepository::cacheVersionKey($therapistId), 0))
        ->toBeGreaterThan($versionBefore)
        ->and(Cache::has($unbookedKey))->toBeFalse()
        ->and(Cache::has($pendingKey))->toBeFalse();
})->with([
    'complete' => [
        AppointmentStatus::Scheduled->value,
        fn (AppointmentSchedule $a, int $t) => app(AppointmentService::class)->complete($a->id, $t),
        -3, // Completed and Missed need a started appointment.
    ],
    'cancel' => [
        AppointmentStatus::Scheduled->value,
        fn (AppointmentSchedule $a, int $t) => app(AppointmentService::class)->cancel($a->id, $t),
    ],
    'markNoShow' => [
        AppointmentStatus::Scheduled->value,
        fn (AppointmentSchedule $a, int $t) => app(AppointmentService::class)->markNoShow($a->id, $t),
        -3,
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
