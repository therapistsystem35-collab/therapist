<?php

declare(strict_types=1);

use App\Domains\Patients\Actions\Patient\UnlinkPatientFromTherapistAction;
use App\Domains\Patients\Exceptions\PatientHasClaimedAccountException;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\DB;

it('deletes the matching pivot row when the therapist unlinks the patient', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);

    app(UnlinkPatientFromTherapistAction::class)->execute($patient->id, (int) $therapist->user_id);

    expect(
        DB::table('patient_therapist_visits')
            ->where('patient_id', $patient->id)
            ->where('therapist_id', (int) $therapist->user_id)
            ->exists()
    )->toBeFalse();
});

it('soft-deletes the patient row when unlinking so it disappears from the therapist list', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);

    app(UnlinkPatientFromTherapistAction::class)->execute($patient->id, (int) $therapist->user_id);

    // Row is gone from the default (scoped) query the list uses.
    expect(Patient::find($patient->id))->toBeNull();

    // Row still exists; it was soft-deleted, not hard-deleted.
    $restored = Patient::withTrashed()->find($patient->id);
    expect($restored)->not->toBeNull()
        ->and($restored->deleted_at)->not->toBeNull();
});

it('blocks unlink when the patient has claimed their account', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);

    User::query()->where('id', $patient->user_id)->update(['account_claimed_at' => now()]);

    expect(fn () => app(UnlinkPatientFromTherapistAction::class)->execute($patient->id, (int) $therapist->user_id))
        ->toThrow(PatientHasClaimedAccountException::class, 'This patient has an active account and cannot be removed.');

    expect(Patient::find($patient->id))->not->toBeNull();
});

it('keeps other therapists pivot rows intact when one therapist unlinks', function (): void {
    $therapist1 = makeTherapistProfile();
    $therapist2 = makeTherapistProfile();
    $patient = makePatient((int) $therapist1->user_id);
    linkPatientToTherapist($patient, (int) $therapist2->user_id);

    app(UnlinkPatientFromTherapistAction::class)->execute($patient->id, (int) $therapist1->user_id);

    // Therapist2's legacy pivot row is untouched.
    expect(
        DB::table('patient_therapist_visits')
            ->where('patient_id', $patient->id)
            ->where('therapist_id', (int) $therapist2->user_id)
            ->exists()
    )->toBeTrue();

    // The patients row is soft-deleted (therapist1 unlinked it).
    expect(Patient::find($patient->id))->toBeNull();
    expect(Patient::withTrashed()->find($patient->id)?->deleted_at)->not->toBeNull();
});

it('keeps patients.therapist_id intact on the soft-deleted row after unlink', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);

    app(UnlinkPatientFromTherapistAction::class)->execute($patient->id, (int) $therapist->user_id);

    // The row is soft-deleted; withTrashed is required to read it.
    $row = Patient::withTrashed()->find($patient->id);
    expect($row)->not->toBeNull()
        ->and((int) $row->therapist_id)->toBe((int) $therapist->user_id)
        ->and($row->deleted_at)->not->toBeNull();
});

it('does not return patients belonging to another therapist', function (): void {
    $therapistA = makeTherapistProfile();
    $therapistB = makeTherapistProfile();

    $patientA = makePatient((int) $therapistA->user_id);
    $patientB = makePatient((int) $therapistB->user_id);

    $ownedByA = Patient::query()
        ->where('therapist_id', (int) $therapistA->user_id)
        ->pluck('id')
        ->all();

    expect($ownedByA)->toContain($patientA->id)
        ->and($ownedByA)->not->toContain($patientB->id);
});
