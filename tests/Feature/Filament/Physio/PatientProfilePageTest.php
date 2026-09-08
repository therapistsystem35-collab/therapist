<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\MedicationHistory;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Patients\Pages\PatientProfile;
use App\Filament\Physio\Patients\Pages\PatientSubjectiveInfo;
use Illuminate\Support\Carbon;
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

    $this->actingAs($user);

    Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientSubjectiveInfo::class)
        ->set('profileForm_profession', 'UpdatedProfession')
        ->call('savePatientInfo')
        ->assertHasNoErrors();

    $patient->refresh()->load('user');

    expect($patient->profession)->toBe('UpdatedProfession')
        ->and($patient->user->first_name)->toBe($originalFirstName);
});

it('adds a medication from the medical history page', function (): void {
    $user = physioTherapistWithProfile();
    $patient = makePatient((int) $user->id);

    $this->actingAs($user);

    Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
        ->test(\App\Filament\Physio\Patients\Pages\PatientMedicalHistory::class)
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

it('embeds physiotherapy case title suggestions on the create case form', function (): void {
    $user = physioTherapistWithProfile();
    $patient = makePatient((int) $user->id);

    $this->actingAs($user);

    Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientProfile::class)
        ->assertSuccessful()
        ->assertSeeHtml('id="case-create-title"')
        ->assertSeeHtml('id="case-create-injury-type"')
        ->assertSeeHtml('tm-typeahead')
        ->assertSee('Left Neck Pain', false)
        ->assertSee('Left Postoperative Knee Rehabilitation', false)
        ->assertSee('Tendinopathy', false)
        ->assertSee('Post-Surgical Rehabilitation', false);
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

    $this->actingAs($user);

    Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientSubjectiveInfo::class)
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

        $this->actingAs($user);

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientSubjectiveInfo::class)
            ->assertSee('Save changes')
            ->assertSet('hasEditablePortalIdentityFields', true)
            ->assertSeeHtml('wire:model="form_blood_type"');
    });

    it('renders read-only with already-set notice when field has a value on unclaimed account', function (): void {
        $user = physioTherapistWithProfile();
        $patient = makePatient((int) $user->id);
        $patient->user->forceFill([
            'first_name' => 'LockedName',
            'last_name' => 'LockedLast',
            'account_claimed_at' => null,
        ])->save();

        $this->actingAs($user);

        $component = Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientSubjectiveInfo::class);

        $component
            ->assertSee('LockedName')
            ->assertSee('Save changes')
            ->assertSee('Filled fields are locked. Blank fields below can still be edited.')
            ->assertDontSeeHtml('wire:model="profileForm_first_name"')
            ->assertSeeHtml('pp-inp--readonly');

        expect(substr_count(
            $component->html(),
            'Filled fields are locked. Blank fields below can still be edited.',
        ))->toBe(1);
    });

    it('renders editable inputs for blank fields on a claimed account', function (): void {
        $user = physioTherapistWithProfile();
        $patient = makePatient((int) $user->id);
        $patient->user->forceFill([
            'blood_type' => null,
            'phone' => null,
            'account_claimed_at' => Carbon::parse('2026-06-20 10:00:00'),
        ])->save();

        $this->actingAs($user);

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientSubjectiveInfo::class)
            ->assertSet('hasEditablePortalIdentityFields', true)
            ->assertSee('Save changes')
            ->assertSeeHtml('wire:model="form_blood_type"')
            ->assertDontSee('This patient has claimed their account');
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

        $this->actingAs($user);

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientSubjectiveInfo::class)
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

        $this->actingAs($user);

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientSubjectiveInfo::class)
            ->set('profileForm_address', $plaintext)
            ->call('saveOverviewDetails')
            ->assertHasNoErrors();

        expect($patient->user->fresh()->address)->toBe($plaintext);

        assertRawColumnEncrypted('users', (int) $patient->user->id, 'address', $plaintext);
    });

    it('saves a single overview identity field without requiring every blank editable field', function (): void {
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

        $this->actingAs($user);

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientSubjectiveInfo::class)
            ->set('form_blood_type', 'A+')
            ->call('saveOverviewDetails')
            ->assertHasNoErrors();

        expect($patient->user->fresh()->blood_type)->toBe('A+')
            ->and($patient->user->fresh()->nationality)->toBeNull()
            ->and($patient->user->fresh()->address)->toBeNull();
    });

    it('saves emergency contact from overview without filling blank identity fields', function (): void {
        $user = physioTherapistWithProfile();
        $patient = makePatient((int) $user->id);
        $patient->user->forceFill([
            'blood_type' => null,
            'address' => null,
            'account_claimed_at' => null,
        ])->save();

        $this->actingAs($user);

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientSubjectiveInfo::class)
            ->set('profileForm_emergency_contact_name', 'Sam Contact')
            ->set('profileForm_emergency_contact_relation', 'Sibling')
            ->call('saveOverviewDetails')
            ->assertHasNoErrors();

        expect($patient->fresh()->emergency_contact_name)->toBe('Sam Contact')
            ->and($patient->fresh()->emergency_contact_relation)->toBe('Sibling')
            ->and($patient->user->fresh()->blood_type)->toBeNull();
    });

    it('shows saved middle name in view mode immediately after portal identity save', function (): void {
        $user = physioTherapistWithProfile();
        $patient = makePatient((int) $user->id);
        $patient->user->forceFill(['middle_name' => null])->save();

        $this->actingAs($user);

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientSubjectiveInfo::class)
            ->set('profileForm_middle_name', 'ali')
            ->call('savePortalIdentity')
            ->assertHasNoErrors()
            ->assertSet('profileForm_middle_name', 'Ali')
            ->assertSee('Ali');
    });

    it('allows saving a blank phone on a claimed account', function (): void {
        Carbon::setTestNow('2026-06-19 15:00:00');

        $user = physioTherapistWithProfile();
        $patient = makePatient((int) $user->id);
        $patient->user->forceFill(['phone' => '+96171110088'])->save();
        $patientUser = $patient->user;
        $patientUser->forceFill([
            'phone' => null,
            'account_claimed_at' => Carbon::parse('2026-06-20 10:00:00'),
        ])->save();

        $this->actingAs($user);

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientSubjectiveInfo::class)
            ->set('profileForm_phone', '+96171234567')
            ->call('savePortalIdentity')
            ->assertHasNoErrors();

        expect($patientUser->fresh()->phone)->toBe('+96171234567');

        Carbon::setTestNow();
    });

    it('allows saving a blank phone on an unclaimed account regardless of patient created_at', function (): void {
        Carbon::setTestNow('2026-06-19 15:00:00');

        $user = physioTherapistWithProfile();
        $patient = makePatient((int) $user->id);
        $patient->forceFill(['created_at' => Carbon::parse('2026-06-19 12:00:00')])->save();
        $patientUser = $patient->user;
        $patientUser->forceFill([
            'phone' => null,
            'account_claimed_at' => null,
        ])->save();

        $this->actingAs($user);

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientSubjectiveInfo::class)
            ->set('profileForm_phone', '+96171234567')
            ->call('savePortalIdentity')
            ->assertHasNoErrors();

        expect($patientUser->fresh()->phone)->toBe('+96171234567');

        Carbon::setTestNow();
    });

    it('returns forbidden when saving a field that became locked after render', function (): void {
        $user = physioTherapistWithProfile();
        $patient = makePatient((int) $user->id);
        $patient->user->forceFill([
            'blood_type' => null,
            'account_claimed_at' => null,
        ])->save();

        $this->actingAs($user);

        $component = Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientSubjectiveInfo::class)
            ->set('form_blood_type', 'A+');

        $patient->user->forceFill(['blood_type' => 'B+'])->save();

        $component->call('savePortalIdentity')->assertForbidden();

        expect($patient->user->fresh()->blood_type)->toBe('B+');
    });

    it('allows emergency contact updates regardless of portal claim status', function (): void {
        $user = physioTherapistWithProfile();
        $patient = makePatient((int) $user->id);
        $patient->user->forceFill([
            'account_claimed_at' => Carbon::parse('2026-06-20 10:00:00'),
        ])->save();

        $this->actingAs($user);

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientSubjectiveInfo::class)
            ->set('profileForm_emergency_contact_name', 'Emergency Person')
            ->call('savePatientContact')
            ->assertHasNoErrors();

        expect($patient->fresh()->emergency_contact_name)->toBe('Emergency Person');
    });

    it('still allows social field updates without changing shared identity', function (): void {
        $user = physioTherapistWithProfile();
        $patient = makePatient((int) $user->id);
        $patient->user->forceFill(['phone' => '+96171110088'])->save();
        $patientUser = $patient->user;

        $this->actingAs($user);

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientSubjectiveInfo::class)
            ->set('profileForm_profession', 'Architect')
            ->call('savePatientInfo')
            ->assertHasNoErrors();

        expect($patient->fresh()->profession)->toBe('Architect')
            ->and($patientUser->fresh()->first_name)->toBe($patientUser->first_name);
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

        $this->actingAs($user);

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientSubjectiveInfo::class)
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

        $this->actingAs($user);

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientSubjectiveInfo::class)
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

    it('lists case and session counts when unlink is blocked by clinical data', function (): void {
        $user = physioTherapistWithProfile();
        $patient = makePatient((int) $user->id);
        $injury = Injury::factory()->forPatient($patient)->create();
        WorkoutSession::factory()->create([
            'injury_id' => $injury->id,
            'therapist_id' => $user->id,
        ]);

        $this->actingAs($user);

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientProfile::class)
            ->call('prepareDeletePatientModal')
            ->assertSet('showUnlinkBlockedModal', true)
            ->assertSet('unlinkBlockedReasons', [
                'You have 1 case',
                'You have 1 session',
            ]);
    });

    it('lists the active account and clinical records together when both block unlink', function (): void {
        $user = physioTherapistWithProfile();
        $patient = makePatient((int) $user->id);
        Injury::factory()->forPatient($patient)->create();
        $patient->user->forceFill(['account_claimed_at' => now()])->save();

        $this->actingAs($user);

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientProfile::class)
            ->call('prepareDeletePatientModal')
            ->assertSet('showUnlinkBlockedModal', true)
            ->assertSet('unlinkBlockedReasons', [
                'You have 1 case',
                'They have an active portal account',
            ]);
    });

    it('lists the active portal account when that is the only unlink block', function (): void {
        $user = physioTherapistWithProfile();
        $patient = makePatient((int) $user->id);
        $patient->user->forceFill(['account_claimed_at' => now()])->save();

        $this->actingAs($user);

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientProfile::class)
            ->call('prepareDeletePatientModal')
            ->assertSet('showUnlinkBlockedModal', true)
            ->assertSet('unlinkBlockedReasons', [
                'They have an active portal account',
            ]);
    });
});
