<?php

declare(strict_types=1);

use App\Domains\Patients\Actions\Patient\UnlinkPatientFromTherapistAction;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\DB;

it('soft deletes the patient when the last therapist removes them', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);

    app(UnlinkPatientFromTherapistAction::class)->execute($patient->id, (int) $therapist->user_id);

    expect(Patient::withTrashed()->find($patient->id)?->deleted_at)->not->toBeNull();
    expect(Patient::find($patient->id))->toBeNull();
});

it('deactivates the user account when the last therapist removes the patient', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);

    User::query()->where('id', $patient->user_id)->update(['account_activated' => true]);

    app(UnlinkPatientFromTherapistAction::class)->execute($patient->id, (int) $therapist->user_id);

    expect((bool) User::query()->find($patient->user_id)?->account_activated)->toBeFalse();
});

it('does not soft delete patient when other therapists are still linked', function (): void {
    $therapist1 = makeTherapistProfile();
    $therapist2 = makeTherapistProfile();
    $patient = makePatient((int) $therapist1->user_id);
    linkPatientToTherapist($patient, (int) $therapist2->user_id);

    app(UnlinkPatientFromTherapistAction::class)->execute($patient->id, (int) $therapist1->user_id);

    expect(DB::table('patient_therapist_visits')->where('patient_user_id', $patient->user_id)->exists())->toBeTrue();
    expect(Patient::find($patient->id))->not->toBeNull();
    expect(Patient::find($patient->id)?->deleted_at)->toBeNull();
});
