<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Patients\Pages\PatientSubjectiveInfo;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

function profileSaveBugPhysio(): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return $user;
}

/**
 * Note: Livewire::test()->set() updates component props directly and does not
 * exercise the browser wire:model / lebanon-phone client binding path. Browser
 * Playwright probes (Phase 2) confirmed flat profileForm_* values DO appear in
 * real /livewire/update payloads; these tests guard DB persistence + partial
 * section writes + rendered HTML after save.
 */

it('saveActivities persists to DB and renders without wiping other sections', function (): void {
    $user = profileSaveBugPhysio();
    $patient = makePatient((int) $user->id);
    $patient->forceFill([
        'clinical_note' => 'KeepClinical',
        'insurance_provider' => 'KeepIns',
    ])->save();

    $this->actingAs($user);

    Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientSubjectiveInfo::class)
        ->set('profileForm_activities_personal', 'Personal daily walks')
        ->set('profileForm_activities_work', 'Standing desk work')
        ->set('profileForm_activities_devices', 'Knee brace')
        ->call('saveActivities')
        ->assertHasNoErrors()
        ->assertSet('profileForm_activities_personal', 'Personal daily walks')
        ->assertSet('profileForm_activities_work', 'Standing desk work')
        ->assertSet('profileForm_activities_devices', 'Knee brace');

    $fresh = $patient->fresh();
    expect($fresh->activities_personal)->toBe('Personal daily walks')
        ->and($fresh->activities_work)->toBe('Standing desk work')
        ->and($fresh->activities_devices)->toBe('Knee brace')
        ->and($fresh->clinical_note)->toBe('KeepClinical')
        ->and($fresh->insurance_provider)->toBe('KeepIns');
});

it('saveNote persists clinical note to DB and renders it', function (): void {
    $user = profileSaveBugPhysio();
    $patient = makePatient((int) $user->id);
    $patient->forceFill(['activities_personal' => 'KeepActivities'])->save();

    $this->actingAs($user);

    Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientSubjectiveInfo::class)
        ->set('profileForm_clinical_note', 'Post-op precautions noted')
        ->call('saveNote')
        ->assertHasNoErrors()
        ->assertSet('editingNote', false)
        ->assertSet('profileForm_clinical_note', 'Post-op precautions noted');

    expect($patient->fresh()->clinical_note)->toBe('Post-op precautions noted')
        ->and($patient->fresh()->activities_personal)->toBe('KeepActivities');

    $raw = DB::table('patients')->where('id', $patient->id)->value('clinical_note');
    expect(str_starts_with((string) $raw, 'eyJ'))->toBeTrue();
});

it('saveClinicalIntakeDetails persists social, activities, and note without wiping insurance', function (): void {
    $user = profileSaveBugPhysio();
    $patient = makePatient((int) $user->id);
    $patient->forceFill([
        'insurance_provider' => 'KeepIns',
        'insurance_holder_name' => 'KeepHolder',
    ])->save();

    $this->actingAs($user);

    Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientSubjectiveInfo::class)
        ->set('profileForm_profession', 'Engineer')
        ->set('profileForm_educational_level', 'University')
        ->set('profileForm_marital_status', 'single')
        ->set('profileForm_nb_children', 0)
        ->set('profileForm_mother_name', 'Mom')
        ->set('profileForm_father_name', 'Dad')
        ->set('profileForm_workplace', 'Acme Clinic')
        ->set('profileForm_work_phone', '+96171112233')
        ->set('profileForm_activities_personal', 'Swimming')
        ->set('profileForm_activities_work', 'Desk work')
        ->set('profileForm_activities_devices', 'None')
        ->set('profileForm_clinical_note', 'Combined clinical note')
        ->call('saveClinicalIntakeDetails')
        ->assertHasNoErrors()
        ->assertSet('profileForm_profession', 'Engineer')
        ->assertSet('profileForm_activities_personal', 'Swimming')
        ->assertSet('profileForm_clinical_note', 'Combined clinical note');

    $fresh = $patient->fresh();
    expect($fresh->profession)->toBe('Engineer')
        ->and($fresh->educational_level)->toBe('University')
        ->and($fresh->marital_status)->toBe('single')
        ->and($fresh->workplace)->toBe('Acme Clinic')
        ->and($fresh->work_phone)->toBe('+96171112233')
        ->and($fresh->activities_personal)->toBe('Swimming')
        ->and($fresh->activities_work)->toBe('Desk work')
        ->and($fresh->activities_devices)->toBe('None')
        ->and($fresh->clinical_note)->toBe('Combined clinical note')
        ->and($fresh->insurance_provider)->toBe('KeepIns')
        ->and($fresh->insurance_holder_name)->toBe('KeepHolder');
});

it('saveInsurance persists provider/holder/phone without wiping activities', function (): void {
    $user = profileSaveBugPhysio();
    $patient = makePatient((int) $user->id);
    $patient->forceFill([
        'activities_personal' => 'KeepActivities',
        'clinical_note' => 'KeepClinical',
    ])->save();

    $this->actingAs($user);

    Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientSubjectiveInfo::class)
        ->set('profileForm_insurance_provider', 'NSSF')
        ->set('profileForm_insurance_holder_name', 'Ada Holder')
        ->set('profileForm_insurance_phone', '+96181999111')
        ->call('saveInsurance')
        ->assertHasNoErrors()
        ->assertSet('profileForm_insurance_provider', 'NSSF')
        ->assertSet('profileForm_insurance_holder_name', 'Ada Holder');

    $fresh = $patient->fresh();
    expect($fresh->insurance_provider)->toBe('NSSF')
        ->and($fresh->insurance_holder_name)->toBe('Ada Holder')
        ->and($fresh->insurance_phone)->toBe('+96181999111')
        ->and($fresh->activities_personal)->toBe('KeepActivities')
        ->and($fresh->clinical_note)->toBe('KeepClinical');
});

it('saveInsuranceReferralDetails persists insurance and referral without wiping clinical note', function (): void {
    $user = profileSaveBugPhysio();
    $patient = makePatient((int) $user->id);
    $patient->forceFill([
        'clinical_note' => 'KeepClinical',
        'activities_personal' => 'KeepActivities',
    ])->save();

    $this->actingAs($user);

    Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientSubjectiveInfo::class)
        ->set('profileForm_insurance_provider', 'Allianz')
        ->set('profileForm_insurance_holder_name', 'Sam Holder')
        ->set('profileForm_insurance_phone', '+96181999000')
        ->set('profileForm_reffered_by', 'Dr. Lee')
        ->set('profileForm_referred_date', '2026-02-01')
        ->set('profileForm_note', 'Knee pain after fall')
        ->set('profileForm_pmh', 'Hypertension')
        ->set('profileForm_family_history', 'Diabetes')
        ->set('profileForm_general_health_status', 'Non-smoker')
        ->set('profileForm_diagnosis', 'ACL sprain')
        ->call('saveInsuranceReferralDetails')
        ->assertHasNoErrors()
        ->assertSet('profileForm_insurance_provider', 'Allianz')
        ->assertSet('profileForm_reffered_by', 'Dr. Lee')
        ->assertSet('profileForm_diagnosis', 'ACL sprain');

    $fresh = $patient->fresh();
    expect($fresh->insurance_provider)->toBe('Allianz')
        ->and($fresh->insurance_holder_name)->toBe('Sam Holder')
        ->and($fresh->insurance_phone)->toBe('+96181999000')
        ->and($fresh->reffered_by)->toBe('Dr. Lee')
        ->and($fresh->referred_date?->format('Y-m-d'))->toBe('2026-02-01')
        ->and($fresh->note)->toBe('Knee pain after fall')
        ->and($fresh->pmh)->toBe('Hypertension')
        ->and($fresh->family_history)->toBe('Diabetes')
        ->and($fresh->general_health_status)->toBe('Non-smoker')
        ->and($fresh->diagnosis)->toBe('ACL sprain')
        ->and($fresh->clinical_note)->toBe('KeepClinical')
        ->and($fresh->activities_personal)->toBe('KeepActivities');
});

it('savePatientContact persists emergency fields without wiping clinical note', function (): void {
    $user = profileSaveBugPhysio();
    $patient = makePatient((int) $user->id);
    $patient->forceFill(['clinical_note' => 'KeepClinical'])->save();

    $this->actingAs($user);

    Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientSubjectiveInfo::class)
        ->set('profileForm_emergency_contact_name', 'Sara Contact')
        ->set('profileForm_emergency_contact_relation', 'Sister')
        ->set('profileForm_family_tel', '+96171110001')
        ->call('savePatientContact')
        ->assertHasNoErrors()
        ->assertSet('profileForm_emergency_contact_name', 'Sara Contact');

    $fresh = $patient->fresh();
    expect($fresh->emergency_contact_name)->toBe('Sara Contact')
        ->and($fresh->emergency_contact_relation)->toBe('Sister')
        ->and($fresh->family_tel)->toBe('+96171110001')
        ->and($fresh->clinical_note)->toBe('KeepClinical');
});

it('accepts long insurance provider names after varchar-to-text widening', function (): void {
    $user = profileSaveBugPhysio();
    $patient = makePatient((int) $user->id);
    $long = str_repeat('A', 40);

    $this->actingAs($user);

    Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientSubjectiveInfo::class)
        ->set('profileForm_insurance_provider', $long)
        ->call('saveInsurance')
        ->assertHasNoErrors();

    expect($patient->fresh()->insurance_provider)->toBe($long);

    $raw = DB::table('patients')->where('id', $patient->id)->value('insurance_provider');
    expect(strlen((string) $raw))->toBeGreaterThan(255)
        ->and($patient->fresh()->insurance_provider)->toBe($long);
});

it('keeps decrypting existing encrypted insurance rows after column widen', function (): void {
    $patient = makePatient();
    $patient->forceFill([
        'insurance_provider' => 'Allianz',
        'insurance_holder_name' => 'Old Holder',
        'insurance_phone' => '+96170111222',
        'emergency_contact_name' => 'Old Contact',
        'emergency_contact_relation' => 'Brother',
    ])->save();

    // Simulate pre-migration ciphertext still readable after TYPE text.
    expect(Schema::getColumnType('patients', 'insurance_provider'))->toBeIn(['text', 'string']);

    $fresh = $patient->fresh();
    expect($fresh->insurance_provider)->toBe('Allianz')
        ->and($fresh->insurance_holder_name)->toBe('Old Holder')
        ->and($fresh->insurance_phone)->toBe('+96170111222')
        ->and($fresh->emergency_contact_name)->toBe('Old Contact')
        ->and($fresh->emergency_contact_relation)->toBe('Brother');

    $raw = DB::table('patients')->where('id', $patient->id)->value('insurance_provider');
    expect(Crypt::decryptString((string) $raw))->toBe('Allianz');
});

describe('PhoneDisplayFormatter', function (): void {
    it('formats compact Lebanon E.164 with spaces', function (): void {
        $formatter = app(PhoneDisplayFormatter::class);

        expect($formatter->format('+96181999222'))->toBe('+961 81 999 222');
    });

    it('formats legacy spaced Lebanon values to the canonical spaced form', function (): void {
        $formatter = app(PhoneDisplayFormatter::class);

        expect($formatter->format('+961 81 999 222'))->toBe('+961 81 999 222');
    });

    it('passthroughs non-Lebanon numbers', function (): void {
        $formatter = app(PhoneDisplayFormatter::class);

        expect($formatter->format('+14155552671'))->toBe('+14155552671')
            ->and($formatter->format(null, '—'))->toBe('—')
            ->and($formatter->format('', 'Not provided'))->toBe('Not provided');
    });
});
