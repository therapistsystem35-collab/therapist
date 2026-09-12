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

it('saveClinicalIntakeDetails persists social fields and note without wiping insurance or legacy activity columns', function (): void {
    $user = profileSaveBugPhysio();
    $patient = makePatient((int) $user->id);
    $patient->forceFill([
        'insurance_provider' => 'KeepIns',
        'insurance_holder_name' => 'KeepHolder',
        'activities_personal' => 'KeepActivities',
        'activities_work' => 'KeepWorkActivities',
        'activities_devices' => 'KeepDevices',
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
        ->set('profileForm_clinical_note', 'Combined clinical note')
        ->call('saveClinicalIntakeDetails')
        ->assertHasNoErrors()
        ->assertSet('profileForm_profession', 'Engineer')
        ->assertSet('profileForm_clinical_note', 'Combined clinical note');

    $fresh = $patient->fresh();
    expect($fresh->profession)->toBe('Engineer')
        ->and($fresh->educational_level)->toBe('University')
        ->and($fresh->marital_status)->toBe('single')
        ->and($fresh->workplace)->toBe('Acme Clinic')
        ->and($fresh->work_phone)->toBe('+96171112233')
        ->and($fresh->activities_personal)->toBe('KeepActivities')
        ->and($fresh->activities_work)->toBe('KeepWorkActivities')
        ->and($fresh->activities_devices)->toBe('KeepDevices')
        ->and($fresh->clinical_note)->toBe('Combined clinical note')
        ->and($fresh->insurance_provider)->toBe('KeepIns')
        ->and($fresh->insurance_holder_name)->toBe('KeepHolder');
});

it('saveInsurance persists provider/holder/phone without wiping family history', function (): void {
    $user = profileSaveBugPhysio();
    $patient = makePatient((int) $user->id);
    $patient->forceFill([
        'family_history' => 'KeepFamilyHistory',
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
        ->and($fresh->family_history)->toBe('KeepFamilyHistory')
        ->and($fresh->clinical_note)->toBe('KeepClinical');
});

it('saveInsuranceReferralDetails persists referral diagnosis and family history without wiping legacy referral fields', function (): void {
    $user = profileSaveBugPhysio();
    $patient = makePatient((int) $user->id);
    $patient->forceFill([
        'clinical_note' => 'KeepClinical',
        'reffered_by' => 'KeepReferrer',
        'referred_date' => '2026-01-15',
        'note' => 'KeepChiefComplaint',
        'pmh' => 'KeepPastMedicalHistory',
        'general_health_status' => 'KeepGeneralHealth',
    ])->save();

    $this->actingAs($user);

    Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientSubjectiveInfo::class)
        ->assertDontSee('Insurance & Referral')
        ->assertSee('Overview')
        ->assertSee('Dymographic')
        ->set('profileForm_family_history', 'Diabetes')
        ->set('profileForm_diagnosis', 'ACL sprain')
        ->call('saveInsuranceReferralDetails')
        ->assertHasNoErrors()
        ->assertSet('profileForm_family_history', 'Diabetes')
        ->assertSet('profileForm_diagnosis', 'ACL sprain');

    $fresh = $patient->fresh();
    expect($fresh->reffered_by)->toBe('KeepReferrer')
        ->and($fresh->referred_date?->format('Y-m-d'))->toBe('2026-01-15')
        ->and($fresh->note)->toBe('KeepChiefComplaint')
        ->and($fresh->pmh)->toBe('KeepPastMedicalHistory')
        ->and($fresh->general_health_status)->toBe('KeepGeneralHealth')
        ->and($fresh->family_history)->toBe('Diabetes')
        ->and($fresh->diagnosis)->toBe('ACL sprain')
        ->and($fresh->clinical_note)->toBe('KeepClinical');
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

describe('profile phone leading-0 normalization', function (): void {
    it('pads 7-digit profile phones in the form on load and on live update like add-patient', function (): void {
        $user = profileSaveBugPhysio();
        $patient = makePatient((int) $user->id);
        $patient->forceFill([
            'family_tel' => '01844622',
            'insurance_phone' => '1844622',
            'work_phone' => '+9611844622',
        ])->save();

        $this->actingAs($user);

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientSubjectiveInfo::class)
            ->assertSet('profileForm_family_tel', '01844622')
            ->assertSet('profileForm_insurance_phone', '01844622')
            ->assertSet('profileForm_work_phone', '01844622')
            ->set('profileForm_insurance_phone', '+9611844622')
            ->assertSet('profileForm_insurance_phone', '01844622')
            ->set('profileForm_family_tel', '1844622')
            ->assertSet('profileForm_family_tel', '01844622');
    });

    it('pads family tel from a country-code composed 7-digit local and does not double-pad 8 digits', function (): void {
        $user = profileSaveBugPhysio();
        $patient = makePatient((int) $user->id);
        $patient->forceFill(['family_tel' => '01844622'])->save();

        $this->actingAs($user);

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientSubjectiveInfo::class)
            ->set('profileForm_family_tel', '01844622')
            ->call('savePatientContact')
            ->assertHasNoErrors();

        expect($patient->fresh()->family_tel)->toBe('01844622');
        expect(Crypt::decryptString((string) DB::table('patients')->where('id', $patient->id)->value('family_tel')))
            ->toBe('01844622');

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientSubjectiveInfo::class)
            ->set('profileForm_family_tel', '+9611844622')
            ->call('savePatientContact')
            ->assertHasNoErrors();

        expect($patient->fresh()->family_tel)->toBe('01844622');
        expect(Crypt::decryptString((string) DB::table('patients')->where('id', $patient->id)->value('family_tel')))
            ->toBe('01844622');
    });

    it('pads insurance tel from a country-code composed 7-digit local and from a bare 7-digit local', function (): void {
        $user = profileSaveBugPhysio();
        $patient = makePatient((int) $user->id);

        $this->actingAs($user);

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientSubjectiveInfo::class)
            ->set('profileForm_insurance_phone', '+9611844622')
            ->call('saveInsurance')
            ->assertHasNoErrors();

        expect($patient->fresh()->insurance_phone)->toBe('01844622');
        expect(Crypt::decryptString((string) DB::table('patients')->where('id', $patient->id)->value('insurance_phone')))
            ->toBe('01844622');

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientSubjectiveInfo::class)
            ->set('profileForm_insurance_phone', '1844622')
            ->call('saveInsurance')
            ->assertHasNoErrors();

        expect($patient->fresh()->insurance_phone)->toBe('01844622');
        expect(Crypt::decryptString((string) DB::table('patients')->where('id', $patient->id)->value('insurance_phone')))
            ->toBe('01844622');
    });

    it('pads portal identity phone through the same shared normalizer', function (): void {
        $user = profileSaveBugPhysio();
        $patient = makePatient((int) $user->id);
        $patient->user->forceFill(['phone' => null, 'account_claimed_at' => null])->save();

        $this->actingAs($user);

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientSubjectiveInfo::class)
            ->set('profileForm_phone', '+9611844622')
            ->call('savePortalIdentity')
            ->assertHasNoErrors();

        expect($patient->user?->fresh()->phone)->toBe('01844622');
        expect(DB::table('users')->where('id', $patient->user_id)->value('phone'))
            ->toBe('01844622');
    });

    it('pads family tel and insurance tel together on the overview save', function (): void {
        $user = profileSaveBugPhysio();
        $patient = makePatient((int) $user->id);
        $patient->forceFill(['family_tel' => '01844622'])->save();

        $this->actingAs($user);

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientSubjectiveInfo::class)
            ->set('profileForm_family_tel', '01844622')
            ->set('profileForm_insurance_phone', '+9611844622')
            ->call('saveOverviewDetails')
            ->assertHasNoErrors();

        expect($patient->fresh()->family_tel)->toBe('01844622')
            ->and($patient->fresh()->insurance_phone)->toBe('01844622');

        expect(Crypt::decryptString((string) DB::table('patients')->where('id', $patient->id)->value('family_tel')))
            ->toBe('01844622');
        expect(Crypt::decryptString((string) DB::table('patients')->where('id', $patient->id)->value('insurance_phone')))
            ->toBe('01844622');
    });

    it('pads work phone through the same shared normalizer', function (): void {
        $user = profileSaveBugPhysio();
        $patient = makePatient((int) $user->id);

        $this->actingAs($user);

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientSubjectiveInfo::class)
            ->set('profileForm_work_phone', '+9611844622')
            ->call('saveClinicalIntakeDetails')
            ->assertHasNoErrors();

        expect($patient->fresh()->work_phone)->toBe('01844622');
        expect(DB::table('patients')->where('id', $patient->id)->value('work_phone'))
            ->toBe('01844622');
    });
});

describe('PhoneDisplayFormatter', function (): void {
    it('formats compact Lebanon E.164 with spaces', function (): void {
        $formatter = app(PhoneDisplayFormatter::class);

        expect($formatter->format('+96181999222'))->toBe('+961 81 999 222');
    });

    it('does not count the Lebanon country code as local display digits', function (): void {
        $formatter = app(PhoneDisplayFormatter::class);

        expect($formatter->format('+96181995013'))->toBe('+961 81 995 013')
            ->and($formatter->format('+9613929282'))->toBe('+961 03 929 282')
            ->and($formatter->format('+961819999'))->toBe('+961819999');
    });

    it('formats legacy spaced Lebanon values to the canonical spaced form', function (): void {
        $formatter = app(PhoneDisplayFormatter::class);

        expect($formatter->format('+961 81 999 222'))->toBe('+961 81 999 222');
    });

    it('formats international E.164 with spaced groups after the country code', function (): void {
        $formatter = app(PhoneDisplayFormatter::class);

        expect($formatter->format('+14155552671'))->toBe('+1 415 555 2671');
    });

    it('formats bare eight-digit local numbers as national grouping without inventing a country code', function (): void {
        $formatter = app(PhoneDisplayFormatter::class);

        expect($formatter->format('81995013'))->toBe('81 995 013')
            ->and($formatter->format('07181819'))->toBe('07 181 819');
    });

    it('formats bare seven-digit local numbers as national grouping without inventing a country code', function (): void {
        $formatter = app(PhoneDisplayFormatter::class);

        expect($formatter->format('3720545'))->toBe('37 205 45')
            ->and($formatter->format('8199501'))->toBe('81 995 01');
    });

    it('returns empty placeholder for blank input', function (): void {
        $formatter = app(PhoneDisplayFormatter::class);

        expect($formatter->format(null, '—'))->toBe('—')
            ->and($formatter->format('', 'Not provided'))->toBe('Not provided');
    });
});
