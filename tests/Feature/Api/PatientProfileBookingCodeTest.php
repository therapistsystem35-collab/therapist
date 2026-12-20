<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\AccountBookingCodeService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

/**
 * @return array{user: User, patient: Patient, code: string}
 */
function bookingCodeProfileContext(): array
{
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);
    $user = User::factory()->patient()->create(['is_active' => true, 'phone' => '+96170111222', 'booking_code_hash' => null, 'booking_code_encrypted' => null]);
    $patient = Patient::factory()->create(['user_id' => $user->id, 'therapist_id' => $therapist->id]);
    $code = (string) app(AccountBookingCodeService::class)->assignIfMissing($user);

    return ['user' => $user, 'patient' => $patient, 'code' => $code];
}

beforeEach(function (): void {
    config([
        'booking.support_whatsapp' => '+96171000000',
        'booking.support_email' => 'help@example.test',
    ]);
});

it('shows the patient their account code and the support contacts on the profile', function (): void {
    ['user' => $user, 'code' => $code] = bookingCodeProfileContext();

    $this->actingAs($user)->getJson('/api/patient/profile')
        ->assertOk()
        ->assertJsonPath('data.bookingCode', $code)
        ->assertJsonPath('data.support.whatsapp', '+96171000000')
        ->assertJsonPath('data.support.email', 'help@example.test');
});

it('falls back to the site contact values when no support contact is set', function (): void {
    config([
        'booking.support_whatsapp' => null,
        'booking.support_email' => null,
        'contact.phone_e164' => '+96111222333',
        'contact.to_email' => 'hello@example.test',
    ]);
    ['user' => $user] = bookingCodeProfileContext();

    $this->actingAs($user)->getJson('/api/patient/profile')
        ->assertOk()
        ->assertJsonPath('data.support.whatsapp', '+96111222333')
        ->assertJsonPath('data.support.email', 'hello@example.test');
});

it('shows a guardian their own code, also while a dependent profile is open, and the dependent none', function (): void {
    ['user' => $guardian, 'patient' => $own, 'code' => $code] = bookingCodeProfileContext();
    $childUser = User::factory()->patient()->create(['first_name' => 'Lina', 'phone' => null, 'booking_code_hash' => null, 'booking_code_encrypted' => null]);
    $child = Patient::factory()->create(['user_id' => $childUser->id, 'therapist_id' => $own->therapist_id]);
    GuardianPatient::factory()->create(['guardian_user_id' => $guardian->id, 'patient_id' => $child->id, 'relationship' => 'mother']);

    $ward = $this->actingAs($guardian)->getJson('/api/patient/profile?patientId='.rawurlencode(EncryptedId::encode((int) $child->id)))
        ->assertOk()
        ->assertJsonPath('data.isGuardian', true)
        ->assertJsonPath('data.bookingCode', $code);

    expect($ward->getContent())->not->toContain('booking_code_hash');
    expect($childUser->refresh()->booking_code_encrypted)->toBeNull();
});

it('has no code before the account is activated', function (): void {
    $user = User::factory()->patient()->create(['booking_code_hash' => null, 'booking_code_encrypted' => null]);
    Patient::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user)->getJson('/api/patient/profile')
        ->assertOk()
        ->assertJsonPath('data.bookingCode', null);
});
