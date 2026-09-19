<?php

declare(strict_types=1);

use App\Domains\Analytics\Physio\Repositories\AnalyticsRepository;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Cache;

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
