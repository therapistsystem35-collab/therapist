<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Patients\Livewire\SubjectiveClinicalIntakeSection;
use App\Filament\Physio\Patients\Livewire\SubjectiveOverviewSection;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/**
 * Regression guard for the Subjective Info save hotfix: a blank phone in a card
 * must not drop the other fields of that save. The client-side cause (Livewire
 * < 3.8.11 merging a queued `$set(phone, '')` over every deferred update) can
 * only be reproduced in a browser; these tests pin the server contract that one
 * save carrying blank phones persists every other field in that same request.
 */
function blankPhoneSavePhysio(): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return $user;
}

function blankPhoneSaveSection(string $component, User $user, int $patientId): Testable
{
    test()->actingAs($user);

    return Livewire::test($component, [
        'encryptedPatientId' => EncryptedId::encode($patientId),
    ]);
}

it('saves every overview field in one save while every phone is blank', function (): void {
    $user = blankPhoneSavePhysio();
    $patient = makePatient((int) $user->id);
    $patient->user->forceFill([
        'first_name' => '',
        'last_name' => '',
        'middle_name' => null,
        'nationality' => null,
        'gender' => null,
        'blood_type' => null,
        'date_of_birth' => null,
        'email' => null,
        'phone' => null,
        'address' => null,
        'account_claimed_at' => null,
    ])->save();
    $patient->forceFill(['family_tel' => null, 'insurance_phone' => null])->save();

    blankPhoneSaveSection(SubjectiveOverviewSection::class, $user, (int) $patient->id)
        ->set('profileForm_first_name', 'Rana')
        ->set('profileForm_middle_name', 'Charlie')
        ->set('profileForm_last_name', 'Haddad')
        ->set('profileForm_nationality', 'Lebanese')
        ->set('profileForm_gender', 'female')
        ->set('form_blood_type', 'A+')
        ->set('profileForm_date_of_birth', '1990-05-05')
        ->set('profileForm_email', 'rana.blankphone@example.com')
        ->set('profileForm_address', 'Hamra, Beirut')
        ->set('profileForm_emergency_contact_name', 'Sami Haddad')
        ->set('profileForm_emergency_contact_relation', 'Brother')
        ->set('profileForm_insurance_provider', 'AXA')
        ->set('profileForm_insurance_holder_name', 'Rana Haddad')
        ->set('profileForm_phone', '')
        ->set('profileForm_family_tel', '')
        ->set('profileForm_insurance_phone', '')
        ->call('saveOverviewDetails')
        ->assertHasNoErrors();

    $identity = $patient->user->fresh();
    expect($identity->first_name)->toBe('Rana')
        ->and($identity->middle_name)->toBe('Charlie')
        ->and($identity->last_name)->toBe('Haddad')
        ->and($identity->nationality)->toBe('Lebanese')
        ->and($identity->gender)->toBe('female')
        ->and($identity->blood_type?->value ?? $identity->blood_type)->toBe('A+')
        ->and($identity->date_of_birth?->format('Y-m-d'))->toBe('1990-05-05')
        ->and($identity->email)->toBe('rana.blankphone@example.com')
        ->and($identity->address)->toBe('Hamra, Beirut')
        ->and($identity->phone)->toBeNull();

    $fresh = $patient->fresh();
    expect($fresh->emergency_contact_name)->toBe('Sami Haddad')
        ->and($fresh->emergency_contact_relation)->toBe('Brother')
        ->and($fresh->insurance_provider)->toBe('AXA')
        ->and($fresh->insurance_holder_name)->toBe('Rana Haddad')
        ->and($fresh->family_tel)->toBeNull()
        ->and($fresh->insurance_phone)->toBeNull();

    assertRawColumnEncrypted('users', (int) $patient->user->id, 'address', 'Hamra, Beirut');
    assertRawColumnEncrypted('patients', (int) $patient->id, 'insurance_provider', 'AXA');
});

it('saves overview fields and stores NULL for a phone cleared in the same save', function (): void {
    $user = blankPhoneSavePhysio();
    $patient = makePatient((int) $user->id);
    $patient->forceFill([
        'family_tel' => '+96171222333',
        'insurance_phone' => '+96181444555',
        'insurance_provider' => 'OldIns',
    ])->save();

    blankPhoneSaveSection(SubjectiveOverviewSection::class, $user, (int) $patient->id)
        ->set('profileForm_family_tel', '')
        ->set('profileForm_insurance_provider', 'NSSF')
        ->set('profileForm_insurance_holder_name', 'Holder Name')
        ->set('profileForm_emergency_contact_name', 'Contact Name')
        ->call('saveOverviewDetails')
        ->assertHasNoErrors();

    $fresh = $patient->fresh();
    expect($fresh->family_tel)->toBeNull()
        ->and($fresh->insurance_phone)->toBe('+96181444555')
        ->and($fresh->insurance_provider)->toBe('NSSF')
        ->and($fresh->insurance_holder_name)->toBe('Holder Name')
        ->and($fresh->emergency_contact_name)->toBe('Contact Name');
});

it('saves every demographic field in one save while the work phone is blank', function (): void {
    $user = blankPhoneSavePhysio();
    $patient = makePatient((int) $user->id);
    $patient->forceFill(['work_phone' => null])->save();

    blankPhoneSaveSection(SubjectiveClinicalIntakeSection::class, $user, (int) $patient->id)
        ->set('profileForm_profession', 'Teacher')
        ->set('profileForm_educational_level', 'University')
        ->set('profileForm_marital_status', 'married')
        ->set('profileForm_nb_children', 2)
        ->set('profileForm_mother_name', 'Mona')
        ->set('profileForm_father_name', 'Fadi')
        ->set('profileForm_first_visit_date', '2026-01-10')
        ->set('profileForm_workplace', 'Acme School')
        ->set('profileForm_work_phone', '')
        ->set('profileForm_clinical_note', 'Low back pain, worse when sitting')
        ->call('saveClinicalIntakeDetails')
        ->assertHasNoErrors();

    $fresh = $patient->fresh();
    expect($fresh->profession)->toBe('Teacher')
        ->and($fresh->educational_level)->toBe('University')
        ->and($fresh->marital_status)->toBe('married')
        ->and($fresh->nb_children)->toBe(2)
        ->and($fresh->mother_name)->toBe('Mona')
        ->and($fresh->father_name)->toBe('Fadi')
        ->and($fresh->first_visit_date?->format('Y-m-d') ?? $fresh->first_visit_date)->toBe('2026-01-10')
        ->and($fresh->workplace)->toBe('Acme School')
        ->and($fresh->work_phone)->toBeNull()
        ->and($fresh->clinical_note)->toBe('Low back pain, worse when sitting');

    assertRawColumnEncrypted('patients', (int) $patient->id, 'clinical_note', 'Low back pain, worse when sitting');
});

it('saves demographic fields and stores NULL for a work phone cleared in the same save', function (): void {
    $user = blankPhoneSavePhysio();
    $patient = makePatient((int) $user->id);
    $patient->forceFill(['work_phone' => '+96171999000', 'profession' => 'Old'])->save();

    blankPhoneSaveSection(SubjectiveClinicalIntakeSection::class, $user, (int) $patient->id)
        ->set('profileForm_work_phone', '')
        ->set('profileForm_profession', 'Nurse')
        ->set('profileForm_clinical_note', 'Updated note')
        ->call('saveClinicalIntakeDetails')
        ->assertHasNoErrors();

    $fresh = $patient->fresh();
    expect($fresh->work_phone)->toBeNull()
        ->and($fresh->profession)->toBe('Nurse')
        ->and($fresh->clinical_note)->toBe('Updated note');
});
