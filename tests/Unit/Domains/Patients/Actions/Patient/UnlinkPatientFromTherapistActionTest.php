<?php

declare(strict_types=1);

use App\Domains\Patients\Actions\Patient\UnlinkPatientFromTherapistAction;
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
            ->where('therapist_id', (int) $therapist->id)
            ->exists()
    )->toBeFalse();
});

it('does not soft delete the patient row when unlinking', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);

    app(UnlinkPatientFromTherapistAction::class)->execute($patient->id, (int) $therapist->user_id);

    expect(Patient::find($patient->id))->not->toBeNull()
        ->and(Patient::find($patient->id)?->deleted_at)->toBeNull();
});

it('does not deactivate the user account when unlinking', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);

    User::query()->where('id', $patient->user_id)->update(['account_activated' => true]);

    app(UnlinkPatientFromTherapistAction::class)->execute($patient->id, (int) $therapist->user_id);

    expect((bool) User::query()->find($patient->user_id)?->account_activated)->toBeTrue();
});

it('keeps other therapists pivot rows intact when one therapist unlinks', function (): void {
    $therapist1 = makeTherapistProfile();
    $therapist2 = makeTherapistProfile();
    $patient = makePatient((int) $therapist1->user_id);
    linkPatientToTherapist($patient, (int) $therapist2->user_id);

    app(UnlinkPatientFromTherapistAction::class)->execute($patient->id, (int) $therapist1->user_id);

    expect(
        DB::table('patient_therapist_visits')
            ->where('patient_id', $patient->id)
            ->where('therapist_id', (int) $therapist2->id)
            ->exists()
    )->toBeTrue();
    expect(Patient::find($patient->id))->not->toBeNull();
    expect(Patient::find($patient->id)?->deleted_at)->toBeNull();
});

it('keeps patients.therapist_id intact after unlink', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);

    app(UnlinkPatientFromTherapistAction::class)->execute($patient->id, (int) $therapist->user_id);

    expect((int) Patient::find($patient->id)?->therapist_id)->toBe((int) $therapist->id);
});

it('does not return patients belonging to another therapist', function (): void {
    $therapistA = makeTherapistProfile();
    $therapistB = makeTherapistProfile();

    $patientA = makePatient((int) $therapistA->user_id);
    $patientB = makePatient((int) $therapistB->user_id);

    $ownedByA = Patient::query()
        ->where('therapist_id', (int) $therapistA->id)
        ->pluck('id')
        ->all();

    expect($ownedByA)->toContain($patientA->id)
        ->and($ownedByA)->not->toContain($patientB->id);
});
