<?php

declare(strict_types=1);

use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Interface\Repositories\IPatientRepository;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Presenters\PatientPresenter;
use App\Domains\Therapists\Models\TherapistProfile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;

it('patients table has is_active column', function (): void {
    expect(Schema::getColumnListing('patients'))->toContain('is_active');
});

it('is_active column defaults to true for new patients in the database', function (): void {
    $patient = Patient::factory()->create();

    $raw = \Illuminate\Support\Facades\DB::table('patients')
        ->where('id', $patient->id)
        ->value('is_active');

    expect((bool) $raw)->toBeTrue();
});

it('computed is_active is true when patient has an active case', function (): void {
    $patient = Patient::factory()->create();

    Injury::factory()->forPatient($patient)->create([
        'status' => 'active',
    ]);

    expect(PatientPresenter::hasActiveCase($patient->fresh()))->toBeTrue();
});

it('computed is_active is false when patient has no active cases', function (): void {
    $patient = Patient::factory()->create();

    Injury::factory()->forPatient($patient)->create([
        'status' => 'closed',
    ]);

    expect(PatientPresenter::hasActiveCase($patient->fresh()))->toBeFalse();
});

it('computed is_active is false when patient has no cases at all', function (): void {
    $patient = Patient::factory()->create();

    expect(PatientPresenter::hasActiveCase($patient->fresh()))->toBeFalse();
});

it('computed is_active ignores the patients.is_active column', function (): void {
    $patient = Patient::factory()->create(['is_active' => false]);

    Injury::factory()->forPatient($patient)->create([
        'status' => 'active',
    ]);

    expect(PatientPresenter::hasActiveCase($patient->fresh()))->toBeTrue();
});

it('deactivates a patient column flag for admin use', function (): void {
    $therapist = TherapistProfile::factory()->create();
    $patient = Patient::factory()->create([
        'therapist_id' => $therapist->user_id,
        'is_active' => true,
    ]);

    app(IPatientService::class)->deactivatePatient($patient->id, $therapist->user_id);

    $raw = \Illuminate\Support\Facades\DB::table('patients')
        ->where('id', $patient->id)
        ->value('is_active');

    expect((bool) $raw)->toBeFalse();
});

it('reactivates a patient column flag for admin use', function (): void {
    $therapist = TherapistProfile::factory()->create();
    $patient = Patient::factory()->inactive()->create([
        'therapist_id' => $therapist->user_id,
    ]);

    app(IPatientService::class)->reactivatePatient($patient->id, $therapist->user_id);

    $raw = \Illuminate\Support\Facades\DB::table('patients')
        ->where('id', $patient->id)
        ->value('is_active');

    expect((bool) $raw)->toBeTrue();
});

it('deactivate action aborts 403 if patient belongs to another therapist', function (): void {
    $therapistA = TherapistProfile::factory()->create();
    $therapistB = TherapistProfile::factory()->create();
    $patient = Patient::factory()->create(['therapist_id' => $therapistA->user_id]);

    expect(fn () => app(IPatientService::class)->deactivatePatient($patient->id, $therapistB->id))
        ->toThrow(HttpException::class);

    $raw = \Illuminate\Support\Facades\DB::table('patients')
        ->where('id', $patient->id)
        ->value('is_active');

    expect((bool) $raw)->toBeTrue();
});

it('reactivate action aborts 403 if patient belongs to another therapist', function (): void {
    $therapistA = TherapistProfile::factory()->create();
    $therapistB = TherapistProfile::factory()->create();
    $patient = Patient::factory()->inactive()->create(['therapist_id' => $therapistA->user_id]);

    expect(fn () => app(IPatientService::class)->reactivatePatient($patient->id, $therapistB->id))
        ->toThrow(HttpException::class);

    $raw = \Illuminate\Support\Facades\DB::table('patients')
        ->where('id', $patient->id)
        ->value('is_active');

    expect((bool) $raw)->toBeFalse();
});

it('countOpenCasesForTherapist returns only patients with open cases for that therapist', function (): void {
    Cache::flush();

    $therapist = TherapistProfile::factory()->create();
    $otherTherapist = TherapistProfile::factory()->create();

    $activePatients = Patient::factory()->count(3)->create([
        'therapist_id' => $therapist->user_id,
    ]);
    foreach ($activePatients as $patient) {
        Injury::factory()->forPatient($patient)->create([
            'status' => 'active',
        ]);
    }

    Patient::factory()->count(2)->create([
        'therapist_id' => $therapist->user_id,
    ]);

    $otherActive = Patient::factory()->count(4)->create([
        'therapist_id' => $otherTherapist->user_id,
    ]);
    foreach ($otherActive as $patient) {
        Injury::factory()->forPatient($patient)->create([
            'status' => 'active',
        ]);
    }

    $count = app(IPatientRepository::class)->countOpenCasesForTherapist($therapist->user_id);

    expect($count)->toBe(3);
});

it('is_active is NOT encrypted in the database', function (): void {
    $patient = Patient::factory()->create(['is_active' => true]);

    $raw = \Illuminate\Support\Facades\DB::table('patients')
        ->where('id', $patient->id)
        ->value('is_active');

    expect((bool) $raw)->toBeTrue();
    expect(is_string($raw) ? $raw : '')->not->toStartWith('eyJ');
});
