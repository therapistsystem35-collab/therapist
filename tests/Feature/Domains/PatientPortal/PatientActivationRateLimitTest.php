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

function activationRateLimitKey(User $patientUser): string
{
    $targetUser = app(IAccountActivationService::class)->resolveActivationTargetUser($patientUser);

    // Must match AccountActivationService::assertActivationSendAllowed() key format.
    return 'portal-activation:'.$targetUser->id;
}

function clearActivationRateLimit(User $patientUser): void
{
    Cache::forget(activationRateLimitKey($patientUser));
}

function sendOneActivationMessage(Patient $patient, User $patientUser, int $actorUserId): void
{
    test()->mock(INotificationDispatcher::class)->shouldReceive('sendActivationMessage')->once();

    app(SendPatientActivationAction::class)->execute(new SendPatientActivationData(
        patientId: (int) $patient->id,
        phone: (string) $patientUser->phone,
        actorUserId: $actorUserId,
    ));
}

describe('SendPatientActivationAction — rate limit', function (): void {
    it('allows 1 send per hour for the same target user and blocks the 2nd', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient, 'therapistUser' => $therapistUser] = rateLimitPatientSetup();

        clearActivationRateLimit($patientUser);

        sendOneActivationMessage($patient, $patientUser, (int) $therapistUser->id);

        expect(fn () => app(SendPatientActivationAction::class)->execute(new SendPatientActivationData(
            patientId: (int) $patient->id,
            phone: (string) $patientUser->phone,
            actorUserId: (int) $therapistUser->id,
        )))->toThrow(ActivationRateLimitException::class, SendPatientActivationAction::RATE_LIMIT_MESSAGE);
    });

    it('allows another send once the rate limit bucket is released', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient, 'therapistUser' => $therapistUser] = rateLimitPatientSetup();

        clearActivationRateLimit($patientUser);

        sendOneActivationMessage($patient, $patientUser, (int) $therapistUser->id);

        expect(fn () => app(SendPatientActivationAction::class)->execute(new SendPatientActivationData(
            patientId: (int) $patient->id,
            phone: (string) $patientUser->phone,
            actorUserId: (int) $therapistUser->id,
        )))->toThrow(ActivationRateLimitException::class);

        clearActivationRateLimit($patientUser);

        $this->mock(INotificationDispatcher::class)->shouldReceive('sendActivationMessage')->once();

        app(SendPatientActivationAction::class)->execute(new SendPatientActivationData(
            patientId: (int) $patient->id,
            phone: (string) $patientUser->phone,
            actorUserId: (int) $therapistUser->id,
        ));
    });

    it('scopes limits per target user so different patients do not share a bucket', function (): void {
        ['patientUser' => $patientAUser, 'patient' => $patientA, 'therapistUser' => $therapistUser] = rateLimitPatientSetup();
        ['patientUser' => $patientBUser, 'patient' => $patientB] = rateLimitPatientSetup();

        clearActivationRateLimit($patientAUser);
        clearActivationRateLimit($patientBUser);

        sendOneActivationMessage($patientA, $patientAUser, (int) $therapistUser->id);

        $this->mock(INotificationDispatcher::class)->shouldReceive('sendActivationMessage')->once();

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
            (int) $profile->user_id,
        );

        $patientUser = $patient->user;
        $targetUser = app(IAccountActivationService::class)->resolveActivationTargetUser($patientUser);
        expect((int) $targetUser->id)->not->toBe((int) $patientUser->id);

        clearActivationRateLimit($patientUser);

        $this->mock(INotificationDispatcher::class)->shouldReceive('sendActivationMessage')->once();

        $action = app(SendPatientActivationAction::class);
        $data = new SendPatientActivationData(
            patientId: (int) $patient->id,
            phone: $guardianPhone,
            actorUserId: (int) $therapistUser->id,
        );

        $action->execute($data);

        expect(Cache::has('portal-activation:'.$targetUser->id))->toBeTrue();
    });

    it('allows only one of two concurrent Cache::add claims on redis', function (): void {
        // Array store is process-local and not atomic across processes — force redis
        // (local Compose default) so this matches production-capable Cache::add semantics.
        config(['cache.default' => 'redis']);
        Cache::store('redis')->flush();

        $key = 'portal-activation:concurrency-'.uniqid('', true);

        $wonA = Cache::store('redis')->add($key, true, AccountActivationService::RATE_LIMIT_WINDOW_SECONDS);
        $wonB = Cache::store('redis')->add($key, true, AccountActivationService::RATE_LIMIT_WINDOW_SECONDS);

        expect($wonA)->toBeTrue()
            ->and($wonB)->toBeFalse()
            ->and(Cache::store('redis')->has($key))->toBeTrue();

        Cache::store('redis')->forget($key);
    });

    it('allows only one concurrent assertActivationSendAllowed under redis', function (): void {
        config(['cache.default' => 'redis']);

        $target = User::factory()->patient()->create([
            'phone' => '+96178'.random_int(100000, 999999),
        ]);
        $key = 'portal-activation:'.$target->id;
        Cache::store('redis')->forget($key);

        $service = app(IAccountActivationService::class);

        $firstAllowed = true;
        try {
            $service->assertActivationSendAllowed($target);
        } catch (ActivationRateLimitException) {
            $firstAllowed = false;
        }

        $secondBlocked = false;
        try {
            $service->assertActivationSendAllowed($target);
        } catch (ActivationRateLimitException) {
            $secondBlocked = true;
        }

        expect($firstAllowed)->toBeTrue()
            ->and($secondBlocked)->toBeTrue()
            ->and(Cache::store('redis')->has($key))->toBeTrue();

        Cache::store('redis')->forget($key);
    });
});

describe('Activation resend UI — rate limit surfacing', function (): void {
    it('surfaces rate limit when resendActivationLinkFromMenu is called twice', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient, 'therapistUser' => $therapistUser] = rateLimitPatientSetup();
        clearActivationRateLimit($patientUser);
        $this->actingAs($therapistUser);

        $this->mock(INotificationDispatcher::class)->shouldReceive('sendActivationMessage')->once();

        $component = Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientProfile::class)
            ->set('activationSendPhone', (string) $patientUser->phone);

        $component->call('resendActivationLinkFromMenu');
        $component->call('resendActivationLinkFromMenu');

        $component
            ->assertSet('portalActivationRateLimitError', SendPatientActivationAction::RATE_LIMIT_MESSAGE)
            ->assertNotified();
    });

    it('surfaces rate limit on admin PatientDetail sendActivationLink', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient] = rateLimitPatientSetup();
        $admin = User::factory()->admin()->create();
        clearActivationRateLimit($patientUser);
        $this->actingAs($admin);

        $this->mock(INotificationDispatcher::class)->shouldReceive('sendActivationMessage')->once();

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
