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
use App\Domains\PatientPortal\Services\AccountActivationService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\PatientDetail;
use App\Filament\Physio\Patients\Pages\PatientProfile;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;

function rateLimitPatientSetup(?string $phone = null): array
{
    $therapistUser = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistUser->id]);
    $patientPhone = $phone ?? fake()->unique()->e164PhoneNumber();

    $patientUser = User::factory()->patient()->create(['phone' => $patientPhone]);
    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $profile->user_id,
    ]);

    return compact('patientUser', 'patient', 'therapistUser', 'profile', 'patientPhone');
}

function rateLimitSettings(int $senderLimit = 30, int $patientLimit = 3): void
{
    $settings = app(\App\Domains\Settings\Interface\Services\IAdminSettingService::class)->getOrCreate();
    $settings->forceFill([
        'activation_sends_per_therapist_per_hour' => $senderLimit,
        'activation_sends_per_patient_per_15min' => $patientLimit,
    ])->save();
}

function activationTargetFixedWindowKey(User $patientUser): string
{
    $targetUser = app(IAccountActivationService::class)->resolveActivationTargetUser($patientUser);
    $windowStart = intdiv(now()->timestamp, 900) * 900;

    return 'portal-activation:'.$targetUser->id.':'.$windowStart;
}

function senderFixedWindowKey(int $actorUserId): string
{
    $windowStart = intdiv(now()->timestamp, 3600) * 3600;

    return 'portal-activation-sender:'.$actorUserId.':'.$windowStart;
}

function sendOneActivationMessage(Patient $patient, User $patientUser, int $actorUserId): void
{
    test()->mock(INotificationDispatcher::class)->shouldReceive('sendActivationMessage')->andReturnTrue();

    app(SendPatientActivationAction::class)->execute(new SendPatientActivationData(
        patientId: (int) $patient->id,
        phone: (string) $patientUser->phone,
        actorUserId: $actorUserId,
    ));
}

beforeEach(function (): void {
    Cache::flush();
});

describe('SendPatientActivationAction — rate limit', function (): void {
    it('allows 3 sends per 15 minutes for the same target user and blocks the 4th by default', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient, 'therapistUser' => $therapistUser] = rateLimitPatientSetup();

        $this->mock(INotificationDispatcher::class)->shouldReceive('sendActivationMessage')->times(3)->andReturnTrue();

        $action = app(SendPatientActivationAction::class);
        $data = new SendPatientActivationData(
            patientId: (int) $patient->id,
            phone: (string) $patientUser->phone,
            actorUserId: (int) $therapistUser->id,
        );

        $action->execute($data);
        $action->execute($data);
        $action->execute($data);

        expect(fn () => $action->execute($data))
            ->toThrow(ActivationRateLimitException::class, AccountActivationService::PATIENT_RATE_LIMIT_MESSAGE);

        expect(Cache::has(activationTargetFixedWindowKey($patientUser)))->toBeTrue();
    });

    it('uses configured per-patient limit values', function (): void {
        rateLimitSettings(patientLimit: 1);
        ['patientUser' => $patientUser, 'patient' => $patient, 'therapistUser' => $therapistUser] = rateLimitPatientSetup();

        sendOneActivationMessage($patient, $patientUser, (int) $therapistUser->id);

        expect(fn () => app(SendPatientActivationAction::class)->execute(new SendPatientActivationData(
            patientId: (int) $patient->id,
            phone: (string) $patientUser->phone,
            actorUserId: (int) $therapistUser->id,
        )))->toThrow(ActivationRateLimitException::class, AccountActivationService::PATIENT_RATE_LIMIT_MESSAGE);
    });

    it('blocks the 31st activation sent by the same actor within an hour by default', function (): void {
        $therapistUser = User::factory()->therapist()->create();
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistUser->id]);

        Cache::put(senderFixedWindowKey((int) $therapistUser->id), 30, 3600);

        $blockedPatientUser = User::factory()->patient()->create(['phone' => fake()->unique()->e164PhoneNumber()]);
        $blockedPatient = Patient::factory()->create([
            'user_id' => $blockedPatientUser->id,
            'therapist_id' => $therapistUser->id,
        ]);

        expect(fn () => app(SendPatientActivationAction::class)->execute(new SendPatientActivationData(
            patientId: (int) $blockedPatient->id,
            phone: (string) $blockedPatientUser->phone,
            actorUserId: (int) $therapistUser->id,
        )))->toThrow(ActivationRateLimitException::class, AccountActivationService::SENDER_RATE_LIMIT_MESSAGE);

        expect(Cache::has(senderFixedWindowKey((int) $therapistUser->id)))->toBeTrue();
    });

    it('uses configured per-sender limit values', function (): void {
        rateLimitSettings(senderLimit: 1);
        ['patientUser' => $patientBUser, 'patient' => $patientB, 'therapistUser' => $therapistUser] = rateLimitPatientSetup();

        Cache::put(senderFixedWindowKey((int) $therapistUser->id), 1, 3600);

        expect(fn () => app(SendPatientActivationAction::class)->execute(new SendPatientActivationData(
            patientId: (int) $patientB->id,
            phone: (string) $patientBUser->phone,
            actorUserId: (int) $therapistUser->id,
        )))->toThrow(ActivationRateLimitException::class, AccountActivationService::SENDER_RATE_LIMIT_MESSAGE);
    });

    it('scopes per-patient limits per target user so different patients do not share a bucket', function (): void {
        rateLimitSettings(senderLimit: 30, patientLimit: 1);
        ['patientUser' => $patientAUser, 'patient' => $patientA, 'therapistUser' => $therapistUser] = rateLimitPatientSetup();
        ['patientUser' => $patientBUser, 'patient' => $patientB] = rateLimitPatientSetup();

        sendOneActivationMessage($patientA, $patientAUser, (int) $therapistUser->id);

        $this->mock(INotificationDispatcher::class)->shouldReceive('sendActivationMessage')->andReturnTrue();

        app(SendPatientActivationAction::class)->execute(new SendPatientActivationData(
            patientId: (int) $patientB->id,
            phone: (string) $patientBUser->phone,
            actorUserId: (int) $therapistUser->id,
        ));
    });

    it('keys the patient limit on the guardian target user for phone-less children', function (): void {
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
            (int) $profile->user_id,
        );

        $patientUser = $patient->user;
        $targetUser = app(IAccountActivationService::class)->resolveActivationTargetUser($patientUser);
        expect((int) $targetUser->id)->not->toBe((int) $patientUser->id);

        $this->mock(INotificationDispatcher::class)->shouldReceive('sendActivationMessage')->andReturnTrue();

        app(SendPatientActivationAction::class)->execute(new SendPatientActivationData(
            patientId: (int) $patient->id,
            phone: $guardianPhone,
            actorUserId: (int) $therapistUser->id,
        ));

        expect(Cache::has(activationTargetFixedWindowKey($patientUser)))->toBeTrue();
    });

    it('marks sender exceptions distinctly from patient exceptions', function (): void {
        rateLimitSettings(senderLimit: 1, patientLimit: 1);
        ['patientUser' => $patientBUser, 'patient' => $patientB, 'therapistUser' => $therapistUser] = rateLimitPatientSetup();

        Cache::put(senderFixedWindowKey((int) $therapistUser->id), 1, 3600);

        try {
            app(SendPatientActivationAction::class)->execute(new SendPatientActivationData(
                patientId: (int) $patientB->id,
                phone: (string) $patientBUser->phone,
                actorUserId: (int) $therapistUser->id,
            ));
        } catch (ActivationRateLimitException $exception) {
            expect($exception->isSenderLimit())->toBeTrue()
                ->and($exception->limitType())->toBe(ActivationRateLimitException::TYPE_SENDER);

            return;
        }

        test()->fail('Expected sender rate limit exception.');
    });
});

describe('Activation resend UI — rate limit surfacing', function (): void {
    it('surfaces patient rate limit when resendActivationLinkFromMenu exceeds the configured patient limit', function (): void {
        rateLimitSettings(patientLimit: 1);
        ['patientUser' => $patientUser, 'patient' => $patient, 'therapistUser' => $therapistUser] = rateLimitPatientSetup();
        $this->actingAs($therapistUser);

        Cache::put(activationTargetFixedWindowKey($patientUser), 1, 900);
        $this->mock(INotificationDispatcher::class)->shouldNotReceive('sendActivationMessage');

        $component = Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientProfile::class)
            ->set('activationSendPhone', (string) $patientUser->phone);

        $component->call('resendActivationLinkFromMenu');

        $component
            ->assertSet('portalActivationRateLimitError', AccountActivationService::PATIENT_RATE_LIMIT_MESSAGE)
            ->assertNotified();
    });

    it('surfaces sender rate limit on admin PatientDetail sendActivationLink', function (): void {
        rateLimitSettings(senderLimit: 1);
        ['patientUser' => $patientBUser, 'patient' => $patientB] = rateLimitPatientSetup();
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        Cache::put(senderFixedWindowKey((int) $admin->id), 1, 3600);
        $this->mock(INotificationDispatcher::class)->shouldNotReceive('sendActivationMessage');

        $component = Livewire::withQueryParams(['patient' => EncryptedId::encode((int) $patientB->id)])
            ->test(PatientDetail::class)
            ->set('activationSendPhone', (string) $patientBUser->phone);

        $component->call('sendActivationLink');

        $component
            ->assertSet('portalActivationRateLimitError', AccountActivationService::SENDER_RATE_LIMIT_MESSAGE)
            ->assertNotified();
    });
});
