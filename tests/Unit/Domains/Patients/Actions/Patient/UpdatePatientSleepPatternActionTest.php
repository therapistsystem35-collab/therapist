<?php

declare(strict_types=1);

use App\Domains\Patients\Actions\Patient\UpdatePatientSleepPatternAction;
use App\Domains\Patients\DTO\Patient\UpdatePatientSleepPatternData;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Users\Models\User;

it('stores sleep_pattern encrypted in the database', function (): void {
    $plaintext = 'Sleeps 6 hours with frequent waking';
    $patient = makePatient();
    $patient->forceFill(['sleep_pattern' => $plaintext])->save();

    expect($patient->fresh()->sleep_pattern)->toBe($plaintext);

    assertRawColumnEncrypted('patients', (int) $patient->id, 'sleep_pattern', $plaintext);
});

it('writes an audit log when sleep pattern is updated', function (): void {
    $profile = makeTherapistProfile();
    $therapist = User::query()->findOrFail($profile->user_id);
    $patient = makePatient((int) $therapist->id);

    $this->actingAs($therapist);

    app(UpdatePatientSleepPatternAction::class)->execute(
        $patient,
        new UpdatePatientSleepPatternData(sleepPattern: 'Seven hours, unbroken'),
    );

    expect(AuditLog::query()
        ->where('action', 'patient.sleep_pattern.updated')
        ->where('entity_id', $patient->id)
        ->exists())->toBeTrue();
});
