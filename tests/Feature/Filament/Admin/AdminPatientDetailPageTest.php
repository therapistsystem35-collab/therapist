<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\PatientPortal\Services\AccountActivationService;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\PatientPortal\Models\AccountActivationToken;
use App\Domains\PatientPortal\Services\AccountActivationService;
use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\PatientDetail;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;

it('loads the correct patient identity and assigned therapist on patient detail', function (): void {
    $admin = User::factory()->admin()->create();
    $therapistUser = User::factory()->therapist()->create([
        'first_name' => 'Sara',
        'last_name' => 'Khouri',
    ]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapistUser->id,
        'type' => TherapistType::PhysicalTherapist,
    ]);

    $patientUser = User::factory()->patient()->create([
        'first_name' => 'Omar',
        'last_name' => 'Haddad',
        'phone' => '+96171111222',
        'email' => 'omar.haddad@example.com',
        'is_active' => true,
    ]);

    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapistUser->id,
        'file_no' => 'FILE-991',
        'is_active' => true,
    ]);

    $this->actingAs($admin);

    $component = Livewire::withQueryParams(['patient' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientDetail::class)
        ->assertSee('Omar Haddad')
        ->assertSee('FILE-991')
        ->assertSee('Physical Therapist')
        ->assertSee('Dr. Sara Khouri')
        ->assertSee('omar.haddad@example.com')
        ->assertSee('+96171111222')
        ->assertSet('isAccountActive', true);

    expect(EncryptedId::decode((string) $component->get('encryptedPatientId')))->toBe((int) $patient->id);
});

it('saves identity edits with lowercase gender values', function (): void {
    $admin = User::factory()->admin()->create();
    $therapistUser = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistUser->id]);

    $patientUser = User::factory()->patient()->create([
        'first_name' => 'Sarah',
        'last_name' => 'Demo',
        'gender' => 'female',
        'date_of_birth' => '1992-06-15',
        'phone' => null,
    ]);

    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapistUser->id,
    ]);

    $this->actingAs($admin);

    Livewire::withQueryParams(['patient' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientDetail::class)
        ->call('startEditIdentity')
        ->assertSet('editGender', 'female')
        ->set('editMiddleName', 'ali')
        ->call('saveIdentity')
        ->assertHasNoErrors()
        ->assertSet('editingIdentity', false);

    $patientUser->refresh();

    expect($patientUser->middle_name)->toBe('Ali')
        ->and($patientUser->gender)->toBe('female');
});

it('stores admin identity address encrypted at rest', function (): void {
    $admin = User::factory()->admin()->create();
    $therapistUser = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistUser->id]);

    $patientUser = User::factory()->patient()->create([
        'first_name' => 'Sarah',
        'last_name' => 'Demo',
        'gender' => 'female',
        'date_of_birth' => '1992-06-15',
        'address' => null,
        'phone' => null,
    ]);

    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapistUser->id,
    ]);

    $plaintext = 'Hamra Street, Beirut';

    $this->actingAs($admin);

    Livewire::withQueryParams(['patient' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientDetail::class)
        ->call('startEditIdentity')
        ->set('editAddress', $plaintext)
        ->call('saveIdentity')
        ->assertHasNoErrors()
        ->assertSet('editingIdentity', false);

    expect($patientUser->fresh()->address)->toBe($plaintext);

    $raw = DB::table('users')->where('id', $patientUser->id)->value('address');

    expect($raw)->not->toBe($plaintext)
        ->and((string) $raw)->toStartWith('eyJ');
});

it('shows the padded local phone in the form after saving identity edits', function (): void {
    $admin = User::factory()->admin()->create();
    $therapistUser = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistUser->id]);

    $patientUser = User::factory()->patient()->create([
        'first_name' => 'Local',
        'last_name' => 'Phone',
        'gender' => 'female',
        'date_of_birth' => '1992-06-15',
        'phone' => null,
    ]);

    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapistUser->id,
    ]);

    $this->actingAs($admin);

    Livewire::withQueryParams(['patient' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientDetail::class)
        ->call('startEditIdentity')
        ->set('editPhone', '3123456')
        ->call('saveIdentity')
        ->assertHasNoErrors()
        ->assertSet('editingIdentity', false);

    Livewire::withQueryParams(['patient' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientDetail::class)
        ->call('startEditIdentity')
        ->assertSet('editPhone', '03123456');

    expect($patientUser->fresh()->phone)->toBe('03123456');
});

it('allows an admin to update a guardian phone and invalidates pending activation links', function (): void {
    $admin = User::factory()->admin()->create();
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);
    $patientUser = User::factory()->patient()->create(['phone' => null, 'first_name' => 'Taym', 'last_name' => 'Saleh']);
    $patient = Patient::factory()->create(['user_id' => $patientUser->id, 'therapist_id' => $therapist->id]);
    $guardian = User::factory()->patient()->create(['phone' => '+23283333308', 'first_name' => 'Roland', 'last_name' => 'Issa']);
    $link = GuardianPatient::factory()->create(['patient_id' => $patient->id, 'guardian_user_id' => $guardian->id, 'relationship' => 'father']);
    $token = app(AccountActivationService::class)->issueActivationLinkData($patientUser);
    $windowStart = intdiv(now()->timestamp, 3600) * 3600;
    Cache::put('portal-activation:'.$guardian->id.':'.$windowStart, 1, 3600);

    $component = Livewire::actingAs($admin)
        ->withQueryParams(['patient' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientDetail::class)
        ->call('openEditGuardianModal', $link->id)
        ->set('editGuardianPhone', '+96171110001')
        ->call('saveGuardianContact')
        ->assertHasNoErrors();

    expect($guardian->fresh()->phone)->toBe('+96171110001')
        ->and(app(AccountActivationService::class)->inspectToken($token->token)->value)->toBe('invalid')
        ->and(Cache::has('portal-activation:'.$guardian->id.':'.$windowStart))->toBeFalse();

    $component->assertSet('activationSendPhone', '+96171110001');
});

it('rejects a guardian phone already used by another account', function (): void {
    $admin = User::factory()->admin()->create();
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);
    $patientUser = User::factory()->patient()->create(['phone' => null]);
    $patient = Patient::factory()->create(['user_id' => $patientUser->id, 'therapist_id' => $therapist->id]);
    $guardian = User::factory()->patient()->create(['phone' => '+96171110002']);
    $link = GuardianPatient::factory()->create(['patient_id' => $patient->id, 'guardian_user_id' => $guardian->id]);
    User::factory()->patient()->create(['phone' => '+96171110003']);

    Livewire::actingAs($admin)
        ->withQueryParams(['patient' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientDetail::class)
        ->call('openEditGuardianModal', $link->id)
        ->set('editGuardianPhone', '+96171110003')
        ->call('saveGuardianContact')
        ->assertHasErrors(['editGuardianPhone' => 'This number is already used by another account.']);
});

it('rejects an invalid guardian phone', function (): void {
    $admin = User::factory()->admin()->create();
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);
    $patientUser = User::factory()->patient()->create(['phone' => null]);
    $patient = Patient::factory()->create(['user_id' => $patientUser->id, 'therapist_id' => $therapist->id]);
    $guardian = User::factory()->patient()->create(['phone' => '+96171110005']);
    $link = GuardianPatient::factory()->create(['patient_id' => $patient->id, 'guardian_user_id' => $guardian->id]);

    Livewire::actingAs($admin)
        ->withQueryParams(['patient' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientDetail::class)
        ->call('openEditGuardianModal', $link->id)
        ->set('editGuardianPhone', 'not a phone')
        ->call('saveGuardianContact')
        ->assertHasErrors(['editGuardianPhone']);
});

it('allows an admin to clear optional DOB and gender without corrupting the encrypted address', function (): void {
    $admin = User::factory()->admin()->create();
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);
    $patientUser = User::factory()->patient()->create([
        'date_of_birth' => '1990-01-01', 'gender' => 'male', 'middle_name' => 'M',
        'email' => 'clear-fields@example.test', 'phone' => '+96171110004', 'address' => 'Hamra',
    ]);
    $patient = Patient::factory()->create(['user_id' => $patientUser->id, 'therapist_id' => $therapist->id]);

    Livewire::actingAs($admin)
        ->withQueryParams(['patient' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientDetail::class)
        ->call('startEditIdentity')
        ->set('editMiddleName', '')
        ->set('editDob', '')
        ->set('editGender', '')
        ->set('editEmail', '')
        ->set('editPhone', '')
        ->set('editNationality', '')
        ->set('editBloodType', '')
        ->set('editAddress', '')
        ->call('saveIdentity')
        ->assertHasNoErrors();

    $patientUser->refresh();
    expect($patientUser->date_of_birth)->toBeNull()->and($patientUser->gender)->toBeNull()
        ->and($patientUser->address)->toBeNull()
        ->and(DB::table('users')->where('id', $patientUser->id)->value('address'))->toBeNull();
});

it('keeps optional identity format validation when values are supplied', function (): void {
    $admin = User::factory()->admin()->create();
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);
    $patientUser = User::factory()->patient()->create();
    $patient = Patient::factory()->create(['user_id' => $patientUser->id, 'therapist_id' => $therapist->id]);

    Livewire::actingAs($admin)
        ->withQueryParams(['patient' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientDetail::class)
        ->call('startEditIdentity')
        ->set('editEmail', 'not-an-email')
        ->set('editDob', now()->addDay()->toDateString())
        ->call('saveIdentity')
        ->assertHasErrors(['editEmail', 'editDob']);
});

it('scopes detail data to the patient record from the query param when the user has multiple therapists', function (): void {
    $admin = User::factory()->admin()->create();

    $therapistA = User::factory()->therapist()->create(['first_name' => 'Alice', 'last_name' => 'One']);
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistA->id]);

    $therapistB = User::factory()->therapist()->create(['first_name' => 'Bob', 'last_name' => 'Two']);
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistB->id]);

    $patientUser = User::factory()->patient()->create([
        'first_name' => 'Nour',
        'last_name' => 'Shared',
    ]);

    $patientWithA = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapistA->id,
        'file_no' => 'A-100',
    ]);

    Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapistB->id,
        'file_no' => 'B-200',
    ]);

    $this->actingAs($admin);

    Livewire::withQueryParams(['patient' => EncryptedId::encode((int) $patientWithA->id)])
        ->test(PatientDetail::class)
        ->assertSee('Nour Shared')
        ->assertSee('A-100')
        ->assertSee('B-200')
        ->assertSee('Dr. Alice One')
        ->assertSee('Dr. Bob Two')
        ->assertSee('View in therapist panel');
});
