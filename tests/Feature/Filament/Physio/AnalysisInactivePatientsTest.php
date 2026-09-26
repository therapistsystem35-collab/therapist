<?php

declare(strict_types=1);

use App\Domains\Analytics\Physio\Exports\InactivePatientsExport;
use App\Domains\Analytics\Physio\Repositories\AnalyticsRepository;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\Analysis;
use Carbon\Carbon;
use Livewire\Livewire;

/**
 * @return array{TherapistProfile, User}
 */
function analysisInactiveMakeTherapist(): array
{
    $user = User::factory()->therapist()->create();
    $therapist = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
    assignTherapistBasicAutomationPlan($user);

    return [$therapist, $user];
}

function analysisInactiveMakePatient(TherapistProfile $therapist, array $overrides = []): Patient
{
    $patientUser = User::factory()->create();

    return Patient::factory()->create(array_merge([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapist->user_id,
        'created_at' => Carbon::today()->subDays(50),
    ], $overrides));
}

function analysisInactiveMakeAppointment(
    TherapistProfile $therapist,
    Patient $patient,
    array $overrides = [],
): AppointmentSchedule {
    return AppointmentSchedule::create(array_merge([
        'therapist_id' => $therapist->user_id,
        'patient_id' => $patient->id,
        'date' => Carbon::today()->subDays(40)->toDateString(),
        'time' => '10:00:00',
        'duration' => 45,
        'type' => 'followup',
        'status' => AppointmentStatus::Completed->value,
    ], $overrides));
}

function analysisInactiveMakeActiveInjury(
    TherapistProfile $therapist,
    Patient $patient,
    array $overrides = [],
): Injury {
    return Injury::factory()->create(array_merge([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
        'status' => 'active',
        'injury_date' => Carbon::today()->subDays(60)->toDateString(),
    ], $overrides));
}

function analysisInactiveSeedPatient(
    TherapistProfile $therapist,
    int $daysSinceActivity,
    bool $withCompletedSession = false,
): Patient {
    $patient = analysisInactiveMakePatient($therapist, [
        'created_at' => Carbon::today()->subDays($daysSinceActivity),
    ]);

    analysisInactiveMakeActiveInjury($therapist, $patient);

    if ($withCompletedSession) {
        analysisInactiveMakeAppointment($therapist, $patient, [
            'date' => Carbon::today()->subDays($daysSinceActivity)->toDateString(),
            'status' => AppointmentStatus::Completed->value,
        ]);
    }

    return $patient;
}

it('caps the Analysis inactive table while preserving the flagged count', function (): void {
    Carbon::setTestNow('2026-06-16');

    [$therapist, $user] = analysisInactiveMakeTherapist();
    $limit = AnalyticsRepository::UI_INACTIVE_LIST_LIMIT;

    for ($i = 0; $i < $limit + 3; $i++) {
        analysisInactiveSeedPatient($therapist, 45);
    }

    $this->actingAs($user);

    $inactive = Livewire::test(Analysis::class)
        ->assertSuccessful()
        ->get('inactivePatients');

    expect($inactive['flagged_count'])->toBe($limit + 3)
        ->and($inactive['patients'])->toHaveCount($limit)
        ->and($inactive['truncated'])->toBeTrue();

    Carbon::setTestNow();
});

it('exports inactive patients with the expected headings and full row count', function (): void {
    Carbon::setTestNow('2026-06-16');

    [$therapist, $user] = analysisInactiveMakeTherapist();

    for ($i = 0; $i < 12; $i++) {
        analysisInactiveSeedPatient($therapist, 45);
    }

    $this->actingAs($user);

    $export = new InactivePatientsExport($therapist->user_id);

    expect($export->headings())->toBe([
        'Patient Name',
        'File No',
        'Phone',
        'Last Session',
        'Days Inactive',
        'Open Cases',
    ])->and($export->collection())->toHaveCount(12);

    Livewire::test(Analysis::class)
        ->call('exportInactivePatients')
        ->assertHasNoErrors();

    Carbon::setTestNow();
});

it('exports inactive patients from live data independent of the widget cache', function (): void {
    Carbon::setTestNow('2026-06-16');

    [$therapist, $user] = analysisInactiveMakeTherapist();
    analysisInactiveSeedPatient($therapist, 45);

    // Poison the UI cache. Appointment/session observers bust this key on real
    // writes; here we prove export never reads the cached UI payload.
    \Illuminate\Support\Facades\Cache::put(
        AnalyticsRepository::inactivePatientsCacheKey($therapist->user_id),
        ['patients' => [], 'flagged_count' => 99],
        3600,
    );

    $this->actingAs($user);

    $cachedInactive = Livewire::test(Analysis::class)
        ->assertSuccessful()
        ->get('inactivePatients');

    expect($cachedInactive['flagged_count'])->toBe(99)
        ->and($cachedInactive['patients'])->toHaveCount(0);

    $export = new InactivePatientsExport($therapist->user_id);

    expect($export->collection())->toHaveCount(1);

    Carbon::setTestNow();
});
