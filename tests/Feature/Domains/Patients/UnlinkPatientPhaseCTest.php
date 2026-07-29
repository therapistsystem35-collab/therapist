<?php

declare(strict_types=1);

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Actions\Patient\UnlinkPatientFromTherapistAction;
use App\Domains\Patients\Exceptions\PatientHasClinicalDataException;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

it('blocks unlink when relationship-scoped cases exist', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);

    Injury::factory()->forPatient($patient)->create();

    expect(fn () => app(UnlinkPatientFromTherapistAction::class)->execute($patient->id, (int) $therapist->user_id))
        ->toThrow(PatientHasClinicalDataException::class, '1 case');

    expect(Patient::find($patient->id))->not->toBeNull();
});

it('allows unlink when only relationship-scoped appointments exist', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);

    AppointmentSchedule::query()->create([
        'patient_id' => $patient->id,
        'therapist_id' => $therapist->user_id,
        'date' => now()->addDay()->toDateString(),
        'time' => '10:00:00',
        'status' => 'scheduled',
        'type' => 'followup',
    ]);

    app(UnlinkPatientFromTherapistAction::class)->execute($patient->id, (int) $therapist->user_id);

    expect(Patient::find($patient->id))->toBeNull()
        ->and(AppointmentSchedule::query()->where('patient_id', $patient->id)->exists())->toBeTrue();
});

it('allows unlink when only relationship-scoped form entries exist', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);

    FormEntry::query()->create([
        'patient_user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
        'assigned_at' => now(),
        'filled_at' => now(),
    ]);

    app(UnlinkPatientFromTherapistAction::class)->execute($patient->id, (int) $therapist->user_id);

    expect(Patient::find($patient->id))->toBeNull()
        ->and(FormEntry::query()->where('patient_user_id', $patient->user_id)->exists())->toBeTrue();
});

it('does not block unlink for user-level medication history from another therapist context', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);

    DB::table('medication_history')->insert([
        'user_id' => $patient->user_id,
        'medicationm_name' => 'Ibuprofen',
        'dosage' => '200mg',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    app(UnlinkPatientFromTherapistAction::class)->execute($patient->id, (int) $therapist->user_id);

    expect(Patient::find($patient->id))->toBeNull();
});

it('rejects unlink when the therapist does not own the patients row', function (): void {
    $therapistA = makeTherapistProfile();
    $therapistB = makeTherapistProfile();
    $patient = makePatient((int) $therapistA->user_id);

    expect(fn () => app(UnlinkPatientFromTherapistAction::class)->execute($patient->id, (int) $therapistB->user_id))
        ->toThrow(AuthorizationException::class);
});

it('removes guardian_patients rows for the unlinked patient record', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $guardian = User::factory()->patient()->create();

    GuardianPatient::query()->create([
        'guardian_user_id' => $guardian->id,
        'patient_id' => $patient->id,
        'relationship' => 'mother',
    ]);

    app(UnlinkPatientFromTherapistAction::class)->execute($patient->id, (int) $therapist->user_id);

    expect(GuardianPatient::query()->where('patient_id', $patient->id)->exists())->toBeFalse();
});

it('soft-deletes orphaned user when last non-trashed patients row is unlinked', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $userId = (int) $patient->user_id;

    app(UnlinkPatientFromTherapistAction::class)->execute($patient->id, (int) $therapist->user_id);

    expect(User::query()->find($userId))->toBeNull();

    $trashedUser = User::withTrashed()->find($userId);
    expect($trashedUser)->not->toBeNull()
        ->and($trashedUser->deleted_at)->not->toBeNull();

    expect(AuditLog::query()->where('action', 'patient.user_orphan_cleanup')->where('entity_id', $userId)->exists())->toBeTrue();
});

it('does not soft-delete user when another active patients row remains', function (): void {
    $therapist1 = makeTherapistProfile();
    $therapist2 = makeTherapistProfile();
    $patient1 = makePatient((int) $therapist1->user_id);
    $userId = (int) $patient1->user_id;

    Patient::factory()->create([
        'user_id' => $userId,
        'therapist_id' => $therapist2->user_id,
    ]);

    linkPatientToTherapist(
        Patient::query()->where('user_id', $userId)->where('therapist_id', $therapist2->user_id)->first(),
        (int) $therapist2->user_id,
    );

    app(UnlinkPatientFromTherapistAction::class)->execute($patient1->id, (int) $therapist1->user_id);

    expect(User::query()->find($userId))->not->toBeNull()
        ->and(User::withTrashed()->find($userId)?->deleted_at)->toBeNull();
});

it('does not soft-delete user who remains linked as a guardian', function (): void {
    $therapist = makeTherapistProfile();
    $guardianPatient = makePatient((int) $therapist->user_id);
    $childPatient = makePatient((int) $therapist->user_id);
    $guardianUserId = (int) $guardianPatient->user_id;

    GuardianPatient::query()->create([
        'guardian_user_id' => $guardianUserId,
        'patient_id' => $childPatient->id,
        'relationship' => 'mother',
    ]);

    app(UnlinkPatientFromTherapistAction::class)->execute($guardianPatient->id, (int) $therapist->user_id);

    expect(User::query()->find($guardianUserId))->not->toBeNull()
        ->and(User::withTrashed()->find($guardianUserId)?->deleted_at)->toBeNull();
});

it('allows admin to unlink a specific patients row without removing other therapist links', function (): void {
    $admin = User::factory()->admin()->create();
    $therapist1 = makeTherapistProfile();
    $therapist2 = makeTherapistProfile();
    $patient1 = makePatient((int) $therapist1->user_id);
    $userId = (int) $patient1->user_id;

    $patient2 = Patient::factory()->create([
        'user_id' => $userId,
        'therapist_id' => $therapist2->user_id,
    ]);
    linkPatientToTherapist($patient2, (int) $therapist2->user_id);

    app(UnlinkPatientFromTherapistAction::class)->execute($patient1->id, (int) $admin->id, asAdmin: true);

    expect(Patient::find($patient1->id))->toBeNull()
        ->and(Patient::find($patient2->id))->not->toBeNull()
        ->and(User::query()->find($userId))->not->toBeNull();
});

it('writes enriched patient.unlinked audit payload', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);

    app(UnlinkPatientFromTherapistAction::class)->execute($patient->id, (int) $therapist->user_id);

    $log = AuditLog::query()
        ->where('action', 'patient.unlinked')
        ->where('entity_id', $patient->id)
        ->sole();

    expect($log->old_values)->toMatchArray([
        'patient_id' => $patient->id,
        'therapist_id' => (int) $therapist->user_id,
        'user_id' => (int) $patient->user_id,
    ])->and($log->new_values)->toMatchArray([
        'outcome' => 'soft_deleted',
        'therapist_profile_id' => (int) $therapist->id,
    ]);
});
