<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\MedicationHistory;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Patients\Pages\PatientProfile;
use Livewire\Livewire;

function physioTherapistWithProfile(): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return $user;
}

it('allows the owning therapist to mount the patient profile page', function (): void {
    $user = physioTherapistWithProfile();
    $patient = makePatient((int) $user->id);

    $this->actingAs($user);

    Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientProfile::class)
        ->assertSuccessful()
        ->assertSet('profileForm_first_name', $patient->user?->first_name);
});

it('renders the patient profile over HTTP for the owning therapist', function (): void {
    $user = physioTherapistWithProfile();
    $patient = makePatient((int) $user->id);

    $url = PatientProfile::getUrl(['patient_id' => EncryptedId::encode((int) $patient->id)], panel: 'physio');

    $this->actingAs($user)
        ->get($url)
        ->assertOk()
        ->assertSee($patient->user?->first_name, false);
});

it('returns forbidden when another therapist opens a patient they do not own', function (): void {
    $owner = physioTherapistWithProfile();
    $intruder = physioTherapistWithProfile();
    $patient = makePatient((int) $owner->id);

    $url = PatientProfile::getUrl(['patient_id' => EncryptedId::encode((int) $patient->id)], panel: 'physio');

    $this->actingAs($intruder)->get($url)->assertForbidden();
});

it('forbids admins from mounting the patient profile page', function (): void {
    $owner = physioTherapistWithProfile();
    $patient = makePatient((int) $owner->id);
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin);

    Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientProfile::class)
        ->assertForbidden();
});

it('returns not found when the encrypted patient id is invalid', function (): void {
    $user = physioTherapistWithProfile();

    $this->actingAs($user);

    Livewire::withQueryParams(['patient_id' => 'not-a-valid-token'])
        ->test(PatientProfile::class)
        ->assertNotFound();
});

it('updates patient info from the profile page', function (): void {
    $user = physioTherapistWithProfile();
    $patient = makePatient((int) $user->id);

    $this->actingAs($user);

    Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientProfile::class)
        ->set('profileForm_first_name', 'UpdatedFirst')
        ->set('profileForm_last_name', 'UpdatedLast')
        ->set('profileForm_date_of_birth', '1990-06-15')
        ->set('profileForm_gender', 'female')
        ->set('profileForm_phone', '+96171234567')
        ->call('savePatientInfo')
        ->assertHasNoErrors();

    $patient->refresh()->load('user');

    expect($patient->user->first_name)->toBe('UpdatedFirst')
        ->and($patient->user->last_name)->toBe('UpdatedLast')
        ->and($patient->phone)->toBe('+96171234567');
});

it('adds a medication from the patient profile page', function (): void {
    $user = physioTherapistWithProfile();
    $patient = makePatient((int) $user->id);

    $this->actingAs($user);

    Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientProfile::class)
        ->call('showAddMedicationForm')
        ->set('medForm_name', 'Ibuprofen')
        ->set('medForm_dosage', '400mg')
        ->set('medForm_frequency', 'Daily')
        ->call('saveMedication')
        ->assertHasNoErrors();

    $medication = MedicationHistory::query()
        ->where('user_id', $patient->user_id)
        ->latest('id')
        ->first();

    expect($medication)->not->toBeNull()
        ->and($medication->medicationm_name)->toBe('Ibuprofen')
        ->and($medication->dosage)->toBe('400mg');
});

it('creates a case from the patient profile page', function (): void {
    $user = physioTherapistWithProfile();
    $patient = makePatient((int) $user->id);

    $this->actingAs($user);

    Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientProfile::class)
        ->set('caseForm.title', 'ACL rehabilitation')
        ->set('caseForm.body_area', 'Knee')
        ->set('caseForm.injury_type', 'Acute')
        ->set('caseForm.severity', 'moderate')
        ->set('caseForm.cause', 'Sports injury')
        ->set('caseForm.injury_date', '2026-05-01')
        ->set('caseForm.diagnose', 'ACL sprain')
        ->set('caseForm.notes', 'Initial case note')
        ->call('createCase')
        ->assertHasNoErrors();

    $case = Injury::query()
        ->where('user_id', $patient->user_id)
        ->where('therapist_id', $user->id)
        ->where('title', 'ACL rehabilitation')
        ->first();

    expect($case)->not->toBeNull()
        ->and($case->body_area)->toBe('Knee')
        ->and($case->status)->toBe('active');
});

it('does not create a case when required fields fail validation', function (): void {
    $user = physioTherapistWithProfile();
    $patient = makePatient((int) $user->id);

    $this->actingAs($user);

    Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientProfile::class)
        ->set('caseForm.title', '')
        ->set('caseForm.body_area', '')
        ->call('createCase')
        ->assertHasErrors(['caseForm.title', 'caseForm.body_area']);

    expect(Injury::query()->where('user_id', $patient->user_id)->count())->toBe(0);
});

it('saves referral and diagnosis from the profile page', function (): void {
    $user = physioTherapistWithProfile();
    $patient = makePatient((int) $user->id);

    $this->actingAs($user);

    Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientProfile::class)
        ->set('profileForm_reffered_by', 'Dr. Referrer')
        ->set('profileForm_referred_date', '2026-01-10')
        ->set('profileForm_diagnosis', 'Chronic low back pain')
        ->call('saveReferral')
        ->assertHasNoErrors();

    $patient->refresh();

    expect($patient->reffered_by)->toBe('Dr. Referrer')
        ->and($patient->diagnosis)->toBe('Chronic low back pain');
});
