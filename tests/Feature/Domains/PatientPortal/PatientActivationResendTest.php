<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Automation\Interface\Services\INotificationDispatcher;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\PatientDetail;
use App\Filament\Physio\Patients\Pages\PatientProfile;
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

describe('Physio 3-dot menu — resend activation link', function (): void {
    it('sends activation WhatsApp message when account is unclaimed', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient, 'therapistUser' => $therapistUser] = makeResendTherapistPatient();
        $this->actingAs($therapistUser);

        $this->mock(INotificationDispatcher::class)->shouldReceive('sendActivationMessage')->once();

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientProfile::class)
            ->call('resendActivationLinkFromMenu')
            ->assertNotified();

        expect($patientUser->fresh()->portal_enabled_at)->not->toBeNull();
    });

    it('shows already logged in toast and sends nothing when account is claimed', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient, 'therapistUser' => $therapistUser] = makeResendTherapistPatient();
        $patientUser->forceFill(['account_claimed_at' => now()])->save();
        $this->actingAs($therapistUser);

        $this->mock(INotificationDispatcher::class)->shouldNotReceive('sendActivationMessage');

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientProfile::class)
            ->call('resendActivationLinkFromMenu')
            ->assertNotified();
    });

    it('renders Resend activation link in the overflow menu', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient, 'therapistUser' => $therapistUser] = makeResendTherapistPatient();
        $patientUser->forceFill(['portal_enabled_at' => now()])->save();
        \App\Domains\PatientPortal\Models\AccountActivationToken::create([
            'user_id' => $patientUser->id,
            'token_hash' => hash('sha256', 'test-activation-token-resend-menu'),
            'expires_at' => now()->addHours(48),
            'consumed_at' => null,
        ]);
        $this->actingAs($therapistUser);

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientProfile::class)
            ->assertSee('Resend activation link');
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
