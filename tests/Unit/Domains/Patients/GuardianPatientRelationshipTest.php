<?php

declare(strict_types=1);

use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use Illuminate\Database\QueryException;

it('creates a guardian patient link between an existing user and patient', function (): void {
    $guardian = User::factory()->patient()->create();
    $patient = Patient::factory()->create();

    $link = GuardianPatient::factory()->create([
        'guardian_user_id' => $guardian->id,
        'patient_id' => $patient->id,
        'relationship' => 'mother',
    ]);

    expect($link->guardian_user_id)->toBe($guardian->id)
        ->and($link->patient_id)->toBe($patient->id)
        ->and($link->relationship)->toBe('mother');
});

it('enforces the unique constraint on guardian_user_id and patient_id', function (): void {
    $guardian = User::factory()->patient()->create();
    $patient = Patient::factory()->create();

    GuardianPatient::factory()->create([
        'guardian_user_id' => $guardian->id,
        'patient_id' => $patient->id,
        'relationship' => 'father',
    ]);

    expect(fn () => GuardianPatient::factory()->create([
        'guardian_user_id' => $guardian->id,
        'patient_id' => $patient->id,
        'relationship' => 'mother',
    ]))->toThrow(QueryException::class);
});

it('returns guardian links from patient guardianLinks relationship', function (): void {
    $patient = Patient::factory()->create();
    $guardianA = User::factory()->patient()->create();
    $guardianB = User::factory()->patient()->create();

    $linkA = GuardianPatient::factory()->create([
        'guardian_user_id' => $guardianA->id,
        'patient_id' => $patient->id,
        'relationship' => 'mother',
    ]);
    $linkB = GuardianPatient::factory()->create([
        'guardian_user_id' => $guardianB->id,
        'patient_id' => $patient->id,
        'relationship' => 'father',
    ]);

    $otherPatient = Patient::factory()->create();
    GuardianPatient::factory()->create([
        'patient_id' => $otherPatient->id,
    ]);

    $links = $patient->fresh()->guardianLinks;

    expect($links)->toHaveCount(2)
        ->and($links->pluck('id')->all())->toEqualCanonicalizing([$linkA->id, $linkB->id]);
});

it('returns dependent links from user dependentLinks relationship', function (): void {
    $guardian = User::factory()->patient()->create();
    $patientA = Patient::factory()->create();
    $patientB = Patient::factory()->create();

    $linkA = GuardianPatient::factory()->create([
        'guardian_user_id' => $guardian->id,
        'patient_id' => $patientA->id,
        'relationship' => 'mother',
    ]);
    $linkB = GuardianPatient::factory()->create([
        'guardian_user_id' => $guardian->id,
        'patient_id' => $patientB->id,
        'relationship' => 'legal guardian',
    ]);

    $otherGuardian = User::factory()->patient()->create();
    GuardianPatient::factory()->create([
        'guardian_user_id' => $otherGuardian->id,
        'patient_id' => $patientA->id,
    ]);

    $links = $guardian->fresh()->dependentLinks;

    expect($links)->toHaveCount(2)
        ->and($links->pluck('id')->all())->toEqualCanonicalizing([$linkA->id, $linkB->id]);
});

it('cascades deletion when the linked patient is hard deleted', function (): void {
    $guardian = User::factory()->patient()->create();
    $patient = Patient::factory()->create();

    $link = GuardianPatient::factory()->create([
        'guardian_user_id' => $guardian->id,
        'patient_id' => $patient->id,
        'relationship' => 'mother',
    ]);

    $patient->forceDelete();

    expect(GuardianPatient::query()->find($link->id))->toBeNull();
});

it('keeps guardian links when the guardian user is soft-deleted', function (): void {
    $guardian = User::factory()->patient()->create();
    $patient = Patient::factory()->create();

    $link = GuardianPatient::factory()->create([
        'guardian_user_id' => $guardian->id,
        'patient_id' => $patient->id,
        'relationship' => 'father',
    ]);

    $guardian->delete();

    expect(GuardianPatient::query()->find($link->id))->not->toBeNull()
        ->and(User::withTrashed()->find($guardian->id)?->deleted_at)->not->toBeNull();
});

it('cascades deletion when the linked guardian user is hard deleted', function (): void {
    $guardian = User::factory()->patient()->create();
    $patient = Patient::factory()->create();

    $link = GuardianPatient::factory()->create([
        'guardian_user_id' => $guardian->id,
        'patient_id' => $patient->id,
        'relationship' => 'father',
    ]);

    $guardian->forceDelete();

    expect(GuardianPatient::query()->find($link->id))->toBeNull();
});

it('defaults reports_access_status to not applicable on a new patient row', function (): void {
    $patient = Patient::factory()->create();

    expect($patient->fresh()->reports_access_status)->toBe(PatientReportsAccessStatus::NotApplicable);
});
