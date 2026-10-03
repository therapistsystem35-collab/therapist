<?php

declare(strict_types=1);

use App\Domains\Analytics\Physio\Exports\UnbookedPatientsExport;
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
function analysisUnbookedMakeTherapist(): array
{
    $user = User::factory()->therapist()->create();
    $therapist = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
    assignTherapistBasicAutomationPlan($user);

    return [$therapist, $user];
}

function analysisUnbookedMakePatient(TherapistProfile $therapist, array $overrides = []): Patient
{
    $patientUser = User::factory()->create();

    return Patient::factory()->create(array_merge([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapist->user_id,
        'created_at' => Carbon::today()->subDays(50),
    ], $overrides));
}

function analysisUnbookedMakeAppointment(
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

function analysisUnbookedMakeActiveInjury(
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

function analysisUnbookedSeedPatient(
    TherapistProfile $therapist,
    int $daysSinceActivity,
    bool $withCompletedSession = false,
): Patient {
    $patient = analysisUnbookedMakePatient($therapist, [
        'created_at' => Carbon::today()->subDays($daysSinceActivity),
    ]);

    analysisUnbookedMakeActiveInjury($therapist, $patient);

    if ($withCompletedSession) {
        analysisUnbookedMakeAppointment($therapist, $patient, [
            'date' => Carbon::today()->subDays($daysSinceActivity)->toDateString(),
            'status' => AppointmentStatus::Completed->value,
        ]);
    }

    return $patient;
}

it('caps the Analysis mid-treatment table while preserving the flagged count', function (): void {
    Carbon::setTestNow('2026-06-16');

    [$therapist, $user] = analysisUnbookedMakeTherapist();
    $limit = AnalyticsRepository::UI_PATIENT_LIST_LIMIT;

    for ($i = 0; $i < $limit + 3; $i++) {
        analysisUnbookedSeedPatient($therapist, 45);
    }

    $this->actingAs($user);

    $unbooked = Livewire::test(Analysis::class)
        ->assertSuccessful()
        ->instance()
        ->resolvedUnbookedPatients();

    expect($unbooked['flagged_count'])->toBe($limit + 3)
        ->and($unbooked['patients'])->toHaveCount($limit)
        ->and($unbooked['truncated'])->toBeTrue();

    Carbon::setTestNow();
});

it('exports mid-treatment patients with the expected headings and full row count', function (): void {
    Carbon::setTestNow('2026-06-16');

    [$therapist, $user] = analysisUnbookedMakeTherapist();

    for ($i = 0; $i < 12; $i++) {
        analysisUnbookedSeedPatient($therapist, 45);
    }

    $this->actingAs($user);

    $export = new UnbookedPatientsExport($therapist->user_id);

    expect($export->headings())->toBe([
        'Patient Name',
        'File No',
        'Phone',
        'Last Activity',
        'Days Since',
        'Open Cases',
    ])->and($export->collection())->toHaveCount(12);

    expect(method_exists(Analysis::class, 'exportUnbookedPatients'))->toBeFalse();

    Carbon::setTestNow();
});

it('has no remaining app or view references to the removed unbooked export Livewire method', function (): void {
    $paths = [
        app_path('Filament/Physio/Pages/Analysis.php'),
        resource_path('views/filament/physio/pages/analysis.blade.php'),
    ];

    foreach ($paths as $path) {
        expect(file_get_contents($path))->not->toContain('exportUnbookedPatients');
    }
});

it('exports mid-treatment patients from live data independent of the widget cache', function (): void {
    Carbon::setTestNow('2026-06-16');

    [$therapist, $user] = analysisUnbookedMakeTherapist();
    analysisUnbookedSeedPatient($therapist, 45);

    // Poison the UI cache. Appointment/session observers bust this key on real
    // writes; here we prove export never reads the cached UI payload.
    \Illuminate\Support\Facades\Cache::put(
        AnalyticsRepository::unbookedPatientsCacheKey($therapist->user_id),
        ['patients' => [], 'flagged_count' => 99],
        3600,
    );

    $this->actingAs($user);

    $cachedUnbooked = Livewire::test(Analysis::class)
        ->assertSuccessful()
        ->instance()
        ->resolvedUnbookedPatients();

    expect($cachedUnbooked['flagged_count'])->toBe(99)
        ->and($cachedUnbooked['patients'])->toHaveCount(0);

    $export = new UnbookedPatientsExport($therapist->user_id);

    expect($export->collection())->toHaveCount(1);

    Carbon::setTestNow();
});
