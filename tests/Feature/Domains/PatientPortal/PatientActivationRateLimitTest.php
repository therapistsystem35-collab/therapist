<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Automation\Exceptions\ActivationRateLimitException;
use App\Domains\Automation\Interface\Services\INotificationDispatcher;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Models\Patient;
use App\Domains\PatientPortal\Actions\SendPatientActivationAction;
use App\Domains\PatientPortal\DTO\SendPatientActivationData;
use App\Domains\PatientPortal\Interface\Services\IAccountActivationService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\PatientDetail;
use App\Filament\Physio\Patients\Pages\PatientProfile;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

function rateLimitPatientSetup(?string $phone = null): array
{
    $therapistUser = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistUser->id]);
    $patientPhone = $phone ?? fake()->unique()->e164PhoneNumber();

    $patientUser = User::factory()->patient()->create(['phone' => $patientPhone]);
    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $profile->id,
    ]);

    return compact('patientUser', 'patient', 'therapistUser', 'profile', 'patientPhone');
}

function activationRateLimitKey(User $patientUser): string
{
    $targetUser = app(IAccountActivationService::class)->resolveActivationTargetUser($patientUser);

    return 'portal-activation:'.$targetUser->id;
}

function sendOneActivationSms(Patient $patient, User $patientUser, int $actorUserId): void
{
    test()->mock(INotificationDispatcher::class)->shouldReceive('sendActivationSms')->once();

    app(SendPatientActivationAction::class)->execute(new SendPatientActivationData(
        patientId: (int) $patient->id,
        phone: (string) $patientUser->phone,
        actorUserId: $actorUserId,
    ));
}

describe('SendPatientActivationAction — rate limit', function (): void {
    it('allows 1 send per hour for the same target user and blocks the 2nd', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient, 'therapistUser' => $therapistUser] = rateLimitPatientSetup();

        RateLimiter::clear(activationRateLimitKey($patientUser));

        sendOneActivationSms($patient, $patientUser, (int) $therapistUser->id);

        expect(fn () => app(SendPatientActivationAction::class)->execute(new SendPatientActivationData(
            patientId: (int) $patient->id,
            phone: (string) $patientUser->phone,
            actorUserId: (int) $therapistUser->id,
        )))->toThrow(ActivationRateLimitException::class, SendPatientActivationAction::RATE_LIMIT_MESSAGE);
    });

    it('allows another send once the rate limit bucket is released', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient, 'therapistUser' => $therapistUser] = rateLimitPatientSetup();

        RateLimiter::clear(activationRateLimitKey($patientUser));

        sendOneActivationSms($patient, $patientUser, (int) $therapistUser->id);

        expect(fn () => app(SendPatientActivationAction::class)->execute(new SendPatientActivationData(
            patientId: (int) $patient->id,
            phone: (string) $patientUser->phone,
            actorUserId: (int) $therapistUser->id,
        )))->toThrow(ActivationRateLimitException::class);

        RateLimiter::clear(activationRateLimitKey($patientUser));

        $this->mock(INotificationDispatcher::class)->shouldReceive('sendActivationSms')->once();

        app(SendPatientActivationAction::class)->execute(new SendPatientActivationData(
            patientId: (int) $patient->id,
            phone: (string) $patientUser->phone,
            actorUserId: (int) $therapistUser->id,
        ));
    });

    it('scopes limits per target user so different patients do not share a bucket', function (): void {
        ['patientUser' => $patientAUser, 'patient' => $patientA, 'therapistUser' => $therapistUser] = rateLimitPatientSetup();
        ['patientUser' => $patientBUser, 'patient' => $patientB] = rateLimitPatientSetup();

        RateLimiter::clear(activationRateLimitKey($patientAUser));
        RateLimiter::clear(activationRateLimitKey($patientBUser));

        sendOneActivationSms($patientA, $patientAUser, (int) $therapistUser->id);

        $this->mock(INotificationDispatcher::class)->shouldReceive('sendActivationSms')->once();

        app(SendPatientActivationAction::class)->execute(new SendPatientActivationData(
            patientId: (int) $patientB->id,
            phone: (string) $patientBUser->phone,
            actorUserId: (int) $therapistUser->id,
        ));
    });

    it('keys the limit on the guardian target user for phone-less children', function (): void {
        $therapistUser = User::factory()->therapist()->create();
        $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistUser->id]);

        $guardianPhone = '+96178119988';
        $patient = app(IPatientService::class)->createForTherapist(
            therapistCreatePatientData(
                (int) $therapistUser->id,
                guardianPatientData((int) $therapistUser->id, [
                    'phone' => null,
                    'guardianPhone' => $guardianPhone,
                ]),
            ),
            (int) $profile->id,
        );

        $patientUser = $patient->user;
        $targetUser = app(IAccountActivationService::class)->resolveActivationTargetUser($patientUser);
        expect((int) $targetUser->id)->not->toBe((int) $patientUser->id);

        RateLimiter::clear(activationRateLimitKey($patientUser));

        $this->mock(INotificationDispatcher::class)->shouldReceive('sendActivationSms')->once();

        $action = app(SendPatientActivationAction::class);
        $data = new SendPatientActivationData(
            patientId: (int) $patient->id,
            phone: $guardianPhone,
            actorUserId: (int) $therapistUser->id,
        );

        $action->execute($data);

        expect(RateLimiter::tooManyAttempts('portal-activation:'.$targetUser->id, 1))->toBeTrue();
    });
});

describe('Activation resend UI — rate limit surfacing', function (): void {
    it('surfaces rate limit on physio profile section sendActivationLink', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient, 'therapistUser' => $therapistUser] = rateLimitPatientSetup();
        RateLimiter::clear(activationRateLimitKey($patientUser));
        $this->actingAs($therapistUser);

        $this->mock(INotificationDispatcher::class)->shouldReceive('sendActivationSms')->once();

        $component = Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientProfile::class)
            ->set('activationSendPhone', (string) $patientUser->phone);

        $component->call('sendActivationLink');
        $component->call('sendActivationLink');

        $component
            ->assertSet('portalActivationRateLimitError', SendPatientActivationAction::RATE_LIMIT_MESSAGE)
            ->assertNotified();
    });

    it('surfaces rate limit on physio 3-dot resendActivationLinkFromMenu', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient, 'therapistUser' => $therapistUser] = rateLimitPatientSetup();
        RateLimiter::clear(activationRateLimitKey($patientUser));
        $this->actingAs($therapistUser);

        $this->mock(INotificationDispatcher::class)->shouldReceive('sendActivationSms')->once();

        $component = Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientProfile::class);

        $component->call('resendActivationLinkFromMenu');
        $component->call('resendActivationLinkFromMenu');

        $component
            ->assertSet('portalActivationRateLimitError', SendPatientActivationAction::RATE_LIMIT_MESSAGE)
            ->assertNotified();
    });

    it('surfaces rate limit on admin PatientDetail sendActivationLink', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient] = rateLimitPatientSetup();
        $admin = User::factory()->admin()->create();
        RateLimiter::clear(activationRateLimitKey($patientUser));
        $this->actingAs($admin);

        $this->mock(INotificationDispatcher::class)->shouldReceive('sendActivationSms')->once();

        $component = Livewire::withQueryParams(['patient' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientDetail::class)
            ->set('activationSendPhone', (string) $patientUser->phone);

        $component->call('sendActivationLink');
        $component->call('sendActivationLink');

        $component
            ->assertSet('portalActivationRateLimitError', SendPatientActivationAction::RATE_LIMIT_MESSAGE)
            ->assertNotified();
    });
});
