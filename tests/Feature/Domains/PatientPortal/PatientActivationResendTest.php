<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Automation\Interface\Services\INotificationDispatcher;
use App\Domains\Patients\Models\Patient;
use App\Domains\PatientPortal\Actions\SendPatientActivationAction;
use App\Domains\PatientPortal\DTO\SendPatientActivationData;
use App\Domains\PatientPortal\Models\AccountActivationToken;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\PatientDetail;
use App\Filament\Physio\Patients\Pages\PatientProfile;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;

function makeResendTherapistPatient(?string $phone = null): array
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

describe('Physio 3-dot menu — portal activation link', function (): void {
    it('shows Send activation link for an unclaimed patient with phone and no pending token', function (): void {
        ['patient' => $patient, 'therapistUser' => $therapistUser] = makeResendTherapistPatient();
        $this->actingAs($therapistUser);

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientProfile::class)
            ->assertSee('Send activation link')
            ->assertDontSee('Resend activation link');
    });

    it('shows Resend activation link when a pending unconsumed token exists', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient, 'therapistUser' => $therapistUser] = makeResendTherapistPatient();
        $patientUser->forceFill(['portal_enabled_at' => now()])->save();
        AccountActivationToken::create([
            'user_id' => $patientUser->id,
            'token_hash' => hash('sha256', 'test-activation-token-resend-menu'),
            'expires_at' => now()->addHours(48),
            'consumed_at' => null,
        ]);
        $this->actingAs($therapistUser);

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientProfile::class)
            ->assertSee('Resend activation link')
            ->assertDontSee('Send activation link');
    });

    it('shows no activation action when the portal account is already claimed', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient, 'therapistUser' => $therapistUser] = makeResendTherapistPatient();
        $patientUser->forceFill(['account_claimed_at' => now()])->save();
        $this->actingAs($therapistUser);

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientProfile::class)
            ->assertDontSee('Send activation link')
            ->assertDontSee('Resend activation link');
    });

    it('shows no activation action when the patient has no phone on file', function (): void {
        $therapistUser = User::factory()->therapist()->create();
        $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistUser->id]);
        $patientUser = User::factory()->patient()->create(['phone' => null]);
        $patient = Patient::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => $profile->user_id,
        ]);
        $this->actingAs($therapistUser);

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientProfile::class)
            ->assertDontSee('Send activation link')
            ->assertDontSee('Resend activation link');
    });

    it('sends activation WhatsApp message for first-send via sendActivationLink', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient, 'therapistUser' => $therapistUser] = makeResendTherapistPatient();
        $this->actingAs($therapistUser);

        $this->mock(INotificationDispatcher::class)->shouldReceive('sendActivationMessage')->andReturnTrue();

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientProfile::class)
            ->call('sendActivationLink')
            ->assertNotified();

        expect($patientUser->fresh()->portal_enabled_at)->not->toBeNull();

        expect(AuditLog::query()
            ->where('action', 'patient.portal_activation_sent')
            ->where('entity_id', $patient->id)
            ->where('user_id', $therapistUser->id)
            ->exists())->toBeTrue();
    });

    it('sends activation WhatsApp message for resend via sendActivationLink', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient, 'therapistUser' => $therapistUser] = makeResendTherapistPatient();
        $patientUser->forceFill(['portal_enabled_at' => now()])->save();
        AccountActivationToken::create([
            'user_id' => $patientUser->id,
            'token_hash' => hash('sha256', 'test-activation-token-resend-send'),
            'expires_at' => now()->addHours(48),
            'consumed_at' => null,
        ]);
        $this->actingAs($therapistUser);

        $this->mock(INotificationDispatcher::class)->shouldReceive('sendActivationMessage')->andReturnTrue();

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientProfile::class)
            ->call('sendActivationLink')
            ->assertNotified();

        expect(AuditLog::query()
            ->where('action', 'patient.portal_activation_resent')
            ->where('entity_id', $patient->id)
            ->where('user_id', $therapistUser->id)
            ->exists())->toBeTrue();
    });

    it('shows already logged in toast and sends nothing when account is claimed', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient, 'therapistUser' => $therapistUser] = makeResendTherapistPatient();
        $patientUser->forceFill(['account_claimed_at' => now()])->save();
        $this->actingAs($therapistUser);

        $this->mock(INotificationDispatcher::class)->shouldNotReceive('sendActivationMessage');

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientProfile::class)
            ->call('sendActivationLink')
            ->assertNotified();
    });

    it('surfaces patient rate-limit message and does not write a false-positive first-send audit', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient, 'therapistUser' => $therapistUser] = makeResendTherapistPatient();
        $this->actingAs($therapistUser);

        Cache::flush();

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

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientProfile::class)
            ->call('sendActivationLink')
            ->assertNotified();

        expect(AuditLog::query()
            ->where('action', 'patient.portal_activation_sent')
            ->where('entity_id', $patient->id)
            ->count())->toBe(3);
    });

    it('renders activation confirm modal markup when send is available', function (): void {
        ['patient' => $patient, 'therapistUser' => $therapistUser] = makeResendTherapistPatient();
        $this->actingAs($therapistUser);

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientProfile::class)
            ->assertSee('activation-link-confirm-modal')
            ->assertSee('Portal activation link');
    });
});

describe('Admin profile section — claimed-account guard', function (): void {
    it('shows already logged in toast and sends nothing when sendActivationLink is invoked on claimed account', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient] = makeResendTherapistPatient();
        $patientUser->forceFill(['account_claimed_at' => now()])->save();
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $this->mock(INotificationDispatcher::class)->shouldNotReceive('sendActivationMessage');

        Livewire::withQueryParams(['patient' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientDetail::class)
            ->set('activationSendPhone', (string) $patientUser->phone)
            ->call('sendActivationLink')
            ->assertNotified();
    });
});
