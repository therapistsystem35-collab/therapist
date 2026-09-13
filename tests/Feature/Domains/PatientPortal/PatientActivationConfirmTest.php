<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Automation\Exceptions\ActivationRateLimitException;
use App\Domains\Automation\Services\NotificationDispatcher;
use App\Domains\Patients\Actions\Admin\AdminCreatePatientAction;
use App\Domains\Patients\DTO\AdminCreatePatientData;
use App\Domains\Patients\DTO\Patient\CreatePatientData;
use App\Domains\Patients\Services\PatientService;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\PatientPortal\Services\AccountActivationService;
use App\Domains\PatientPortal\DTO\SendPatientActivationData;
use App\Domains\PatientPortal\Models\AccountActivationToken;
use App\Domains\PatientPortal\Services\PatientPortalActivationService;
use App\Core\Audit\Models\AuditLog;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\PatientDetail;
use App\Filament\Physio\Patients\Pages\PatientProfile;
use App\Filament\Physio\Patients\Pages\PatientSubjectiveInfo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;

function makeB2Therapist(): array
{
    $user = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return ['user' => $user, 'profile' => $profile];
}

function makeB2Patient(?string $phone = null): array
{
    ['user' => $therapistUser, 'profile' => $profile] = makeB2Therapist();
    $patientPhone = $phone ?? fake()->unique()->e164PhoneNumber();

    $patientUser = User::factory()->patient()->create(['phone' => $patientPhone]);
    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $profile->user_id,
    ]);

    return compact('patientUser', 'patient', 'therapistUser', 'profile', 'patientPhone');
}

function makeB2PatientWithGuardian(?string $patientPhone = null, ?string $guardianPhone = null): array
{
    $context = makeB2Patient($patientPhone);
    $guardianUser = User::factory()->patient()->create([
        'phone' => $guardianPhone ?? fake()->unique()->e164PhoneNumber(),
    ]);

    GuardianPatient::factory()->create([
        'guardian_user_id' => $guardianUser->id,
        'patient_id' => $context['patient']->id,
    ]);

    return array_merge($context, ['guardianUser' => $guardianUser]);
}

describe('Manual-only activation on patient creation', function (): void {
    it('does not send WhatsApp message when physio creates a new patient', function (): void {
        ['user' => $therapistUser, 'profile' => $profile] = makeB2Therapist();
        $this->mock(NotificationDispatcher::class)->shouldNotReceive('sendActivationMessage');

        $dto = new CreatePatientData(
            therapistUserId: (int) $therapistUser->id,
            firstName: 'Test',
            middleName: null,
            lastName: 'Patient',
            dateOfBirth: '1990-01-01',
            gender: 'male',
            phone: '+96171000001',
            email: null,
        );

        $patient = app(PatientService::class)->createForTherapist($dto, (int) $profile->user_id);

        expect(AuditLog::query()->where('action', 'patient.portal_activation_sent')->where('entity_id', $patient->id)->exists())->toBeFalse();
        expect(AccountActivationToken::query()->count())->toBe(0);
    });

    it('does not send WhatsApp message when admin creates a new patient', function (): void {
        ['profile' => $profile] = makeB2Therapist();
        $this->mock(NotificationDispatcher::class)->shouldNotReceive('sendActivationMessage');

        $dto = new AdminCreatePatientData(
            phone: '+96171000099',
            firstName: 'Admin',
            lastName: 'Patient',
            middleName: null,
            dateOfBirth: '1985-06-15',
            gender: 'female',
            email: null,
            therapistProfileId: (int) $profile->id,
            existingUserId: null,
        );

        app(AdminCreatePatientAction::class)->execute($dto);

        expect(AuditLog::query()->where('action', 'patient.portal_activation_sent')->exists())->toBeFalse();
        expect(AccountActivationToken::query()->count())->toBe(0);
    });
});

describe('B2 — AccountActivationService', function (): void {
    it('sends exactly one activation WhatsApp message via B1 listener path', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient, 'therapistUser' => $therapistUser] = makeB2Patient();

        $this->mock(NotificationDispatcher::class)->shouldReceive('sendActivationMessage')->andReturnTrue();

        app(AccountActivationService::class)->sendPatientActivationData(new SendPatientActivationData(
            patientId: (int) $patient->id,
            phone: (string) $patientUser->phone,
            actorUserId: (int) $therapistUser->id,
        ));

        expect(AccountActivationToken::query()->where('user_id', $patientUser->id)->count())->toBe(1)
            ->and(AuditLog::query()->where('action', 'patient.portal_activation_sent')->where('entity_id', $patient->id)->where('user_id', $therapistUser->id)->exists())->toBeTrue();
    });

    it('saves corrected phone before sending', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient, 'therapistUser' => $therapistUser] = makeB2Patient('+96171111111');
        $corrected = '+96172222222';

        $this->mock(NotificationDispatcher::class)->shouldReceive('sendActivationMessage')->andReturnTrue();

        app(AccountActivationService::class)->sendPatientActivationData(new SendPatientActivationData(
            patientId: (int) $patient->id,
            phone: $corrected,
            actorUserId: (int) $therapistUser->id,
        ));

        expect($patientUser->fresh()->phone)->toBe($corrected);
    });

    it('writes resend audit when a prior token existed', function (): void {
        Carbon::setTestNow('2026-09-02 10:00:00');

        ['patientUser' => $patientUser, 'patient' => $patient, 'therapistUser' => $therapistUser] = makeB2Patient();
        $admin = User::factory()->admin()->create();

        $this->mock(NotificationDispatcher::class)->shouldReceive('sendActivationMessage')->twice()->andReturnTrue();

        $action = app(AccountActivationService::class);
        $data = new SendPatientActivationData((int) $patient->id, (string) $patientUser->phone, (int) $therapistUser->id);
        $action->sendPatientActivationData($data);

        Carbon::setTestNow('2026-09-02 11:00:00');

        $action->sendPatientActivationData(new SendPatientActivationData((int) $patient->id, (string) $patientUser->phone, (int) $admin->id));

        expect(AuditLog::query()->where('action', 'patient.portal_activation_resent')->where('entity_id', $patient->id)->count())->toBe(1);

        Carbon::setTestNow();
    });

    it('throws ActivationRateLimitException after 1 send per hour for the same patient', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient, 'therapistUser' => $therapistUser] = makeB2Patient();

        $this->mock(NotificationDispatcher::class)->shouldReceive('sendActivationMessage')->once()->andReturnTrue();

        $action = app(AccountActivationService::class);
        $data = new SendPatientActivationData((int) $patient->id, (string) $patientUser->phone, (int) $therapistUser->id);

        $action->sendPatientActivationData($data);

        expect(fn () => $action->sendPatientActivationData($data))->toThrow(ActivationRateLimitException::class);
    });
});

describe('B2 — profile activation section context', function (): void {
    it('shows first-send section for a direct patient without a guardian', function (): void {
        ['patient' => $patient] = makeB2Patient('+96173333333');

        $context = app(PatientPortalActivationService::class)->buildContext($patient);

        expect($context->showSection)->toBeTrue()
            ->and($context->hasPriorSend)->toBeFalse()
            ->and($context->recipientLabel)->toBe('Patient');
    });

    it('shows section for a patient linked to a guardian', function (): void {
        ['patient' => $patient, 'patientPhone' => $patientPhone] = makeB2PatientWithGuardian('+96173333333');

        $context = app(PatientPortalActivationService::class)->buildContext($patient);

        expect($context->showSection)->toBeTrue()
            ->and($context->phone)->toBe($patientPhone)
            ->and($context->recipientLabel)->toBe('Patient')
            ->and($context->usesGuardianPhone)->toBeFalse();
    });

    it('prefills guardian phone when patient has no phone', function (): void {
        ['profile' => $profile] = makeB2Therapist();
        $patientUser = User::factory()->patient()->create(['phone' => null]);
        $guardianUser = User::factory()->patient()->create(['phone' => '+96174444444']);
        $patient = Patient::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => $profile->user_id,
        ]);
        GuardianPatient::factory()->create([
            'guardian_user_id' => $guardianUser->id,
            'patient_id' => $patient->id,
        ]);

        $context = app(PatientPortalActivationService::class)->buildContext($patient);

        expect($context->showSection)->toBeTrue()
            ->and($context->phone)->toBe('+96174444444')
            ->and($context->recipientLabel)->toBe('Guardian')
            ->and($context->usesGuardianPhone)->toBeTrue();
    });

    it('hides section once activation token is consumed', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient] = makeB2Patient();
        AccountActivationToken::query()->create([
            'user_id' => $patientUser->id,
            'token_hash' => hash('sha256', 'consumed-token'),
            'expires_at' => now()->addDay(),
            'consumed_at' => now(),
        ]);

        $context = app(PatientPortalActivationService::class)->buildContext($patient);

        expect($context->showSection)->toBeFalse();
    });
});

describe('B2 — admin PatientDetail activation section', function (): void {
    it('renders activation section with send button and no legacy resend controls', function (): void {
        ['patient' => $patient] = makeB2PatientWithGuardian();
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        Livewire::withQueryParams(['patient' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientDetail::class)
            ->assertSee('Send portal activation link')
            ->assertSee('Send activation link')
            ->assertDontSee('Enable Portal Access')
            ->assertDontSee('Re-send Activation');
    });

    it('sends activation link from admin profile section', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient] = makeB2PatientWithGuardian();
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $this->mock(NotificationDispatcher::class)->shouldReceive('sendActivationMessage')->andReturnTrue();

        Livewire::withQueryParams(['patient' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientDetail::class)
            ->set('activationSendPhone', (string) $patientUser->phone)
            ->call('sendActivationLink')
            ->assertHasNoErrors()
            ->assertNotified();
    });
});

describe('B2 — physio PatientProfile manual send', function (): void {
    it('does not render inline activation section on physio profile', function (): void {
        ['patient' => $patient, 'therapistUser' => $therapistUser] = makeB2PatientWithGuardian();
        $this->actingAs($therapistUser);

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientProfile::class)
            ->assertDontSee('Activate guardian portal access')
            ->assertDontSee('id="patient-portal-activation"');
    });

    it('allows therapist to resend activation from the overflow menu', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient, 'therapistUser' => $therapistUser] = makeB2PatientWithGuardian();
        $this->actingAs($therapistUser);

        $this->mock(NotificationDispatcher::class)->shouldReceive('sendActivationMessage')->andReturnTrue();

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientProfile::class)
            ->call('resendActivationLinkFromMenu')
            ->assertHasNoErrors();

        expect($patientUser->fresh()->portal_enabled_at)->not->toBeNull();
    });

    it('hides activation section after portal is active', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient, 'therapistUser' => $therapistUser] = makeB2Patient();
        $patientUser->forceFill(['account_claimed_at' => now()])->save();
        $this->actingAs($therapistUser);

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientSubjectiveInfo::class)
            ->assertSee('Portal active')
            ->assertDontSee('Send activation link');
    });

    it('shows already logged in toast and sends nothing when sendActivationLink is invoked on claimed account', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient, 'therapistUser' => $therapistUser] = makeB2Patient();
        $patientUser->forceFill(['account_claimed_at' => now()])->save();
        $this->actingAs($therapistUser);

        $this->mock(NotificationDispatcher::class)->shouldNotReceive('sendActivationMessage');

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientProfile::class)
            ->set('activationSendPhone', (string) $patientUser->phone)
            ->call('sendActivationLink')
            ->assertNotified();
    });
});
