<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\MedicationHistory;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Patients\Livewire\SubjectiveClinicalIntakeSection;
use App\Filament\Physio\Patients\Livewire\SubjectiveOverviewSection;
use App\Filament\Physio\Patients\Pages\PatientProfile;
use Illuminate\Support\Carbon;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

function physioTherapistWithProfile(): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return $user;
}

function subjectiveOverviewSection(User $user, int $patientId): Testable
{
    test()->actingAs($user);

    return Livewire::test(SubjectiveOverviewSection::class, [
        'encryptedPatientId' => EncryptedId::encode($patientId),
    ]);
}

function subjectiveClinicalSection(User $user, int $patientId): Testable
{
    test()->actingAs($user);

    return Livewire::test(SubjectiveClinicalIntakeSection::class, [
        'encryptedPatientId' => EncryptedId::encode($patientId),
    ]);
}

it('allows the owning therapist to mount the patient profile page', function (): void {
    $user = physioTherapistWithProfile();
    $patient = makePatient((int) $user->id);

    $this->actingAs($user);

    Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientProfile::class)
        ->assertSuccessful()
        ->assertSee($patient->user?->first_name, false);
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

it('updates patient info from the subjective info page', function (): void {
    $user = physioTherapistWithProfile();
    $patient = makePatient((int) $user->id);
    $patient->user->forceFill(['phone' => '+96171110088'])->save();
    $originalFirstName = $patient->user->first_name;

    subjectiveClinicalSection($user, (int) $patient->id)
        ->set('profileForm_profession', 'UpdatedProfession')
        ->call('savePatientInfo')
        ->assertHasNoErrors();

    $patient->refresh()->load('user');

    expect($patient->profession)->toBe('UpdatedProfession')
        ->and($patient->user->first_name)->toBe($originalFirstName);
});

it('adds a medication from the medical history medications island', function (): void {
    $user = physioTherapistWithProfile();
    $patient = makePatient((int) $user->id);

    $this->actingAs($user);

    Livewire::test(\App\Filament\Physio\Patients\Livewire\PatientMedicationsSection::class, [
        'encryptedPatientId' => EncryptedId::encode((int) $patient->id),
        'eagerLoad' => true,
    ])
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

it('saves referral and diagnosis from the subjective info page', function (): void {
    $user = physioTherapistWithProfile();
    $patient = makePatient((int) $user->id);

    subjectiveClinicalSection($user, (int) $patient->id)
        ->set('profileForm_reffered_by', 'Dr. Referrer')
        ->set('profileForm_referred_date', '2026-01-10')
        ->set('profileForm_diagnosis', 'Chronic low back pain')
        ->call('saveReferral')
        ->assertHasNoErrors();

    $patient->refresh();

    expect($patient->reffered_by)->toBe('Dr. Referrer')
        ->and($patient->diagnosis)->toBe('Chronic low back pain');
});

describe('Physio PatientSubjectiveInfo - portal identity field locks', function (): void {
    it('renders an editable input for a blank field on an unclaimed account', function (): void {
        $user = physioTherapistWithProfile();
        $patient = makePatient((int) $user->id);
        $patient->user->forceFill([
            'blood_type' => null,
            'account_claimed_at' => null,
        ])->save();

        subjectiveOverviewSection($user, (int) $patient->id)
            ->assertSee('Save changes')
            ->assertSet('hasEditablePortalIdentityFields', true)
            ->assertSeeHtml('wire:model="form_blood_type"');
    });

    it('renders read-only with already-set notice when field has a value on a claimed account', function (): void {
        $user = physioTherapistWithProfile();
        $patient = makePatient((int) $user->id);
        $patient->user->forceFill([
            'first_name' => 'LockedName',
            'last_name' => 'LockedLast',
            'middle_name' => 'M',
            'date_of_birth' => '1990-01-01',
            'gender' => 'female',
            'phone' => '+96170000001',
            'email' => 'locked@example.com',
            'nationality' => 'L',
            'blood_type' => 'A+',
            'address' => 'Tripoli',
            'account_claimed_at' => Carbon::parse('2026-06-20 10:00:00'),
        ])->save();

        subjectiveOverviewSection($user, (int) $patient->id)
            ->assertSet('hasEditablePortalIdentityFields', false)
            ->assertSee('Already set')
            ->assertSee('Save changes')
            ->assertDontSeeHtml('wire:model="profileForm_first_name"')
            ->assertSeeHtml('pp-inp--readonly');
    });

    it('stores therapist overview address encrypted at rest', function (): void {
        $user = physioTherapistWithProfile();
        $patient = makePatient((int) $user->id);
        $patient->user->forceFill([
            'first_name' => 'LockedName',
            'last_name' => 'LockedLast',
            'middle_name' => null,
            'date_of_birth' => '1990-01-01',
            'gender' => 'female',
            'phone' => '+96171110088',
            'email' => 'locked-overview@example.com',
            'nationality' => null,
            'blood_type' => null,
            'address' => null,
            'account_claimed_at' => null,
        ])->save();

        $plaintext = 'tarik matar';

        subjectiveOverviewSection($user, (int) $patient->id)
            ->set('profileForm_address', $plaintext)
            ->call('saveOverviewDetails')
            ->assertHasNoErrors();

        expect($patient->user->fresh()->address)->toBe($plaintext);

        assertRawColumnEncrypted('users', (int) $patient->user->id, 'address', $plaintext);
    });

    it('saves emergency contact from overview without filling blank identity fields', function (): void {
        $user = physioTherapistWithProfile();
        $patient = makePatient((int) $user->id);
        $patient->user->forceFill([
            'blood_type' => null,
            'address' => null,
            'account_claimed_at' => null,
        ])->save();

        subjectiveOverviewSection($user, (int) $patient->id)
            ->set('profileForm_emergency_contact_name', 'Sam Contact')
            ->set('profileForm_emergency_contact_relation', 'Sibling')
            ->call('saveOverviewDetails')
            ->assertHasNoErrors();

        expect($patient->fresh()->emergency_contact_name)->toBe('Sam Contact')
            ->and($patient->fresh()->emergency_contact_relation)->toBe('Sibling')
            ->and($patient->user->fresh()->blood_type)->toBeNull();
    });
});

describe('Physio PatientSubjectiveInfo - reports file access status', function (): void {
    it('shows declined files access status and a resend button when the patient has claimed their account', function (): void {
        $user = physioTherapistWithProfile();
        $patient = makePatient((int) $user->id);
        $patient->forceFill([
            'reports_access_status' => \App\Domains\Patients\Enums\PatientReportsAccessStatus::Declined->value,
        ])->save();
        $patient->user->forceFill(['account_claimed_at' => now()])->save();

        subjectiveOverviewSection($user, (int) $patient->id)
            ->assertSee('Files access: Declined')
            ->assertSee('Resend access request')
            ->call('resendReportsAccessRequest')
            ->assertSee('Files access: Pending');

        expect($patient->fresh()->reports_access_status)->toBe(\App\Domains\Patients\Enums\PatientReportsAccessStatus::Pending);
    });

    it('shows accepted files access status without a resend button when approved', function (): void {
        $user = physioTherapistWithProfile();
        $patient = makePatient((int) $user->id);
        $patient->forceFill([
            'reports_access_status' => \App\Domains\Patients\Enums\PatientReportsAccessStatus::Approved->value,
        ])->save();

        subjectiveOverviewSection($user, (int) $patient->id)
            ->assertSee('Files access: Accepted')
            ->assertDontSee('Resend access request');
    });
});

describe('Physio PatientProfile - unlink blocked reasons', function (): void {
    it('shows remove from list when the patient has no linked case or session data', function (): void {
        $user = physioTherapistWithProfile();
        $patient = makePatient((int) $user->id);

        $this->actingAs($user);

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientProfile::class)
            ->assertSet('canRemoveFromList', true)
            ->assertSee('Remove from list');
    });

    it('hides remove from list when the patient already has linked clinical data', function (): void {
        $user = physioTherapistWithProfile();
        $patient = makePatient((int) $user->id);
        Injury::factory()->forPatient($patient)->create();

        $this->actingAs($user);

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientProfile::class)
            ->assertSet('canRemoveFromList', false)
            ->assertDontSee('Remove from list');
    });
});
