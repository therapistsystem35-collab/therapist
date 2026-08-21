<?php

declare(strict_types=1);

use App\Domains\Automation\Interface\Services\INotificationDispatcher;
use App\Domains\PatientPortal\Actions\ResendDuePatientActivationLinksAction;
use App\Domains\PatientPortal\Actions\SendPatientActivationAction;
use App\Domains\PatientPortal\DTO\SendPatientActivationData;
use App\Domains\PatientPortal\Interface\Services\IAccountActivationService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

function dueActivationPatientSetup(?string $phone = null): array
{
    $therapistUser = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistUser->id]);
    $patientPhone = $phone ?? fake()->unique()->e164PhoneNumber();

    $patientUser = User::factory()->patient()->create([
        'phone' => $patientPhone,
        'portal_enabled_at' => now(),
    ]);

    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapistUser->id,
    ]);

    return compact('patientUser', 'patient', 'therapistUser', 'patientPhone');
}

function clearDueActivationRateLimit(User $patientUser): void
{
    $targetUser = app(IAccountActivationService::class)->resolveActivationTargetUser($patientUser);
    Cache::forget('portal-activation:'.$targetUser->id);
}

describe('ResendDuePatientActivationLinksAction', function (): void {
    it('resends activation links for unclaimed patients after the interval', function (): void {
        Carbon::setTestNow('2026-07-21 10:00:00');

        ['patientUser' => $patientUser, 'patient' => $patient, 'therapistUser' => $therapistUser, 'patientPhone' => $patientPhone] = dueActivationPatientSetup();

        clearDueActivationRateLimit($patientUser);

        $this->mock(INotificationDispatcher::class)->shouldReceive('sendActivationMessage')->andReturnTrue();

        app(SendPatientActivationAction::class)->execute(new SendPatientActivationData(
            patientId: (int) $patient->id,
            phone: $patientPhone,
            actorUserId: (int) $therapistUser->id,
        ));

        Carbon::setTestNow('2026-07-21 12:00:00');
        clearDueActivationRateLimit($patientUser);

        $this->mock(INotificationDispatcher::class)->shouldReceive('sendActivationMessage')->andReturnTrue();

        $sent = app(ResendDuePatientActivationLinksAction::class)->execute();

        expect($sent)->toBe(1);
    });

    it('skips patients whose activation target has claimed their account', function (): void {
        Carbon::setTestNow('2026-07-21 10:00:00');

        ['patientUser' => $patientUser, 'patient' => $patient, 'therapistUser' => $therapistUser, 'patientPhone' => $patientPhone] = dueActivationPatientSetup();

        clearDueActivationRateLimit($patientUser);

        $this->mock(INotificationDispatcher::class)->shouldReceive('sendActivationMessage')->andReturnTrue();

        app(SendPatientActivationAction::class)->execute(new SendPatientActivationData(
            patientId: (int) $patient->id,
            phone: $patientPhone,
            actorUserId: (int) $therapistUser->id,
        ));

        $patientUser->forceFill(['account_claimed_at' => now()])->save();

        Carbon::setTestNow('2026-07-21 12:00:00');
        clearDueActivationRateLimit($patientUser);

        $this->mock(INotificationDispatcher::class)->shouldNotReceive('sendActivationMessage');

        $sent = app(ResendDuePatientActivationLinksAction::class)->execute();

        expect($sent)->toBe(0);
    });

    it('skips patients when the last activation was sent within the interval', function (): void {
        Carbon::setTestNow('2026-07-21 10:00:00');

        ['patientUser' => $patientUser, 'patient' => $patient, 'therapistUser' => $therapistUser, 'patientPhone' => $patientPhone] = dueActivationPatientSetup();

        clearDueActivationRateLimit($patientUser);

        $this->mock(INotificationDispatcher::class)->shouldReceive('sendActivationMessage')->andReturnTrue();

        app(SendPatientActivationAction::class)->execute(new SendPatientActivationData(
            patientId: (int) $patient->id,
            phone: $patientPhone,
            actorUserId: (int) $therapistUser->id,
        ));

        Carbon::setTestNow('2026-07-21 10:30:00');
        clearDueActivationRateLimit($patientUser);

        $this->mock(INotificationDispatcher::class)->shouldNotReceive('sendActivationMessage');

        $sent = app(ResendDuePatientActivationLinksAction::class)->execute();

        expect($sent)->toBe(0);
    });

    it('skips patients without a phone destination', function (): void {
        Carbon::setTestNow('2026-07-21 10:00:00');

        ['patientUser' => $patientUser, 'patient' => $patient] = dueActivationPatientSetup('');
        $patientUser->forceFill(['phone' => null])->save();

        Carbon::setTestNow('2026-07-21 12:00:00');

        $this->mock(INotificationDispatcher::class)->shouldNotReceive('sendActivationMessage');

        $sent = app(ResendDuePatientActivationLinksAction::class)->execute();

        expect($sent)->toBe(0);
    });
});
