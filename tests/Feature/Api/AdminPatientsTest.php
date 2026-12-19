<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\AdminPatientService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

beforeEach(function (): void {
    $this->withoutVite();
    cache()->forget(AdminPatientService::STATS_CACHE_KEY);
    cache()->forget(AdminPatientService::TOTAL_COUNT_CACHE_KEY);
});

it('lists patients for an admin and hides numeric ids', function (): void {
    $admin = User::factory()->admin()->create();
    $patient = Patient::factory()->create();
    $patient->load('user');

    $response = $this->actingAs($admin)
        ->getJson('/api/admin/patients')
        ->assertOk()
        ->assertJsonStructure([
            'data' => [['id', 'name', 'initials', 'file_no', 'email', 'phone_display', 'phone_kind', 'case_status', 'case_variant', 'is_active', 'relationship_count', 'therapist']],
            'meta' => ['total', 'per_page', 'current_page', 'last_page'],
            'stats' => ['total', 'active', 'open', 'closed'],
            'phone_countries',
        ])
        ->assertJsonPath('stats.total', 1)
        ->assertJsonPath('data.0.file_no', $patient->file_no);

    $id = $response->json('data.0.id');

    expect($id)->toBeString()
        ->and(EncryptedId::decode($id))->toBe((int) $patient->id)
        ->and($response->json('data.0'))->not->toHaveKey('user_id');
});

it('refuses the patient directory to a therapist', function (): void {
    $therapist = User::factory()->therapist()->create();

    $this->actingAs($therapist)
        ->getJson('/api/admin/patients')
        ->assertForbidden();
});

it('shows a patient and toggles the account', function (): void {
    $admin = User::factory()->admin()->create();
    $patient = Patient::factory()->create();
    $patient->load('user');
    GuardianPatient::factory()->create(['patient_id' => $patient->id, 'relationship' => 'mother']);
    $id = EncryptedId::encode((int) $patient->id);

    $this->actingAs($admin)
        ->getJson('/api/admin/patients/'.rawurlencode($id))
        ->assertOk()
        ->assertJsonStructure([
            'data' => [
                'id', 'name', 'initials', 'file_no', 'is_active', 'date_of_birth', 'age', 'gender', 'phone_display', 'email',
                'nationality', 'blood_type', 'address', 'created_on', 'last_login_at', 'discipline', 'therapist',
                'full_name', 'has_password',
                'account' => ['account_type', 'created_by'],
                'therapists' => [['id', 'name', 'type', 'plan', 'file_no', 'first_visit']],
                'portal' => ['badge', 'can_send', 'phone', 'recipient_label', 'uses_guardian_phone', 'has_prior_send', 'last_sent', 'guardian'],
                'edit' => ['first_name', 'last_name', 'middle_name', 'date_of_birth', 'gender', 'email', 'phone', 'nationality', 'blood_type', 'address'],
                'guardians' => [['id', 'name', 'phone_display', 'email', 'relationship', 'active_patient_count', 'has_claimed_account', 'edit' => ['first_name', 'last_name', 'phone', 'relationship']]],
                'guardians_need_phone',
                'phone_countries',
                'nationalities',
                'blood_types',
            ],
        ])
        ->assertJsonPath('data.file_no', $patient->file_no)
        ->assertJsonPath('data.is_active', true)
        ->assertJsonPath('data.account.account_type', 'Patient')
        ->assertJsonPath('data.name', trim($patient->user->first_name.' '.$patient->user->last_name))
        ->assertJsonMissingPath('data.password');

    $this->actingAs($admin)
        ->patchJson('/api/admin/patients/'.rawurlencode($id).'/active', ['is_active' => false])
        ->assertOk()
        ->assertJsonPath('data.is_active', false);

    expect($patient->user->fresh()->is_active)->toBeFalse();
});

it('rejects a patient create with no therapist', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->postJson('/api/admin/patients', [
            'first_name' => 'Nora',
            'last_name' => 'Haddad',
            'date_of_birth' => '1990-01-01',
            'gender' => 'female',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['therapist_id']);
});

it('rejects on admin add-patient what the physio add-patient rules reject', function (): void {
    $admin = User::factory()->admin()->create();
    User::factory()->create(['email' => 'taken@example.com']);

    $this->actingAs($admin)
        ->postJson('/api/admin/patients', [
            'first_name' => 'Nora',
            'last_name' => 'Haddad',
            'date_of_birth' => '1890-01-01',
            'gender' => 'female',
            'email' => 'taken@example.com',
            'therapist_id' => 'x',
            'guardian_relationship' => 'uncle',
            'password' => 'short',
        ])
        ->assertUnprocessable()
        ->assertJsonPath('errors.date_of_birth.0', 'Date of birth must be after 1900-01-01.')
        ->assertJsonPath('errors.email.0', 'This email address is already registered.')
        ->assertJsonPath('errors.guardian_relationship.0', 'Please select a valid guardian relationship.')
        ->assertJsonPath('errors.password.0', 'Password must be at least 8 characters.');
});

it('accepts the email of the existing user an admin links', function (): void {
    $admin = User::factory()->admin()->create();
    $existing = User::factory()->create(['email' => 'taken@example.com']);

    $this->actingAs($admin)
        ->postJson('/api/admin/patients', [
            'existing_user_id' => EncryptedId::encode((int) $existing->id),
            'first_name' => '',
            'last_name' => 'Haddad',
            'date_of_birth' => '1990-01-01',
            'gender' => 'female',
            'email' => 'taken@example.com',
            'therapist_id' => 'x',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['first_name'])
        ->assertJsonMissingValidationErrors(['email']);
});

it('redirects the patients page to the react preview', function (): void {
    config(['theralink.react_preview' => true]);
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get('/admin-dashboard/patients')
        ->assertOk()->assertSee('id="root"', false);
});

it('describes the permanent delete of a soft-deleted patient without the numeric user id', function (): void {
    $admin = User::factory()->admin()->create();
    $patient = Patient::factory()->create();
    $patient->delete();
    $id = EncryptedId::encode((int) $patient->id);

    $response = $this->actingAs($admin)
        ->getJson('/api/admin/patients/'.rawurlencode($id).'/deletion')
        ->assertOk()
        ->assertJsonStructure(['data' => ['lines', 'requires_guardian_ack', 'summary']]);

    expect($response->json('data.summary'))->not->toHaveKey('user_id');

    $this->actingAs($admin)
        ->deleteJson('/api/admin/patients/'.rawurlencode($id), ['confirm' => 'nope'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['confirm']);
});

it('rejects an add-patient search with too little to search on and throttles repeated searches', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->postJson('/api/admin/patients/search', ['phone' => '12'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.phone.0', 'Enter at least 4 digits of phone number to search.');

    config(['theralink.rate_limits.admin_patient_search_per_minute' => 1]);

    $this->actingAs($admin)
        ->postJson('/api/admin/patients/search', ['first_name' => 'Nora'])
        ->assertStatus(429)
        ->assertJsonPath('message', 'Please wait a moment before searching again.');
});

it('refuses a patient detail, its deletion summary and the search to a therapist', function (): void {
    $therapist = User::factory()->therapist()->create();
    $patient = Patient::factory()->create();
    $id = rawurlencode(EncryptedId::encode((int) $patient->id));

    $this->actingAs($therapist)->getJson('/api/admin/patients/'.$id)->assertForbidden();
    $this->actingAs($therapist)->getJson('/api/admin/patients/'.$id.'/deletion')->assertForbidden();
    $this->actingAs($therapist)->postJson('/api/admin/patients/search', ['first_name' => 'Nora'])->assertForbidden();
    $this->actingAs($therapist)->patchJson('/api/admin/patients/'.$id.'/active', ['is_active' => false])->assertForbidden();
});

it('prints the patient detail the way the Filament page does: years, "M d, Y" dates and every therapist relationship', function (): void {
    $admin = User::factory()->admin()->create();
    $patient = Patient::factory()->create();
    $patient->user->update(['date_of_birth' => now()->subYears(36)->subDays(3)->toDateString()]);
    $id = EncryptedId::encode((int) $patient->id);

    $data = $this->actingAs($admin)
        ->getJson('/api/admin/patients/'.rawurlencode($id))
        ->assertOk()
        ->json('data');

    expect($data['age'])->toBe('36 years')
        ->and($data['date_of_birth'])->toBe($patient->user->fresh()->date_of_birth->format('M d, Y'))
        ->and($data['created_on'])->toBe($patient->created_at->format('M d, Y'))
        ->and($data['therapists'])->toHaveCount(1)
        ->and($data['therapists'][0]['file_no'])->toBe($patient->file_no);
});

it('lists every active therapist for the add-patient form when no term is given', function (): void {
    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create();
    $profile->load('user');

    $response = $this->actingAs($admin)
        ->getJson('/api/admin/patients/therapists')
        ->assertOk()
        ->assertJsonStructure(['data' => [['id', 'name', 'type', 'email', 'phone']]]);

    expect(EncryptedId::decode($response->json('data.0.id')))->toBe((int) $profile->id)
        ->and($response->json('data.0.email'))->toBe($profile->user->email);
});

it('refuses an add-patient create when the phone already belongs to a patient of the chosen therapist', function (): void {
    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create();
    $patient = Patient::factory()->create(['therapist_id' => $profile->user_id]);
    $patient->user->update(['phone' => '+96170123456']);

    $payload = [
        'first_name' => 'Nora',
        'last_name' => 'Haddad',
        'date_of_birth' => '1990-01-01',
        'gender' => 'female',
        'phone' => '+96170123456',
        'therapist_id' => EncryptedId::encode((int) $profile->id),
        'is_clinic_patient' => true,
        'is_private_patient' => false,
    ];

    $this->actingAs($admin)
        ->postJson('/api/admin/patients', [...$payload, 'direct_create' => true])
        ->assertUnprocessable()
        ->assertJsonPath('errors.phone.0', 'A patient with this phone number is already assigned to the selected therapist.');

    $this->actingAs($admin)
        ->postJson('/api/admin/patients', $payload)
        ->assertUnprocessable()
        ->assertJsonPath('errors.phone.0', 'A patient with this phone number already exists. Search again and select them from the results.');
});

it('asks for a practice setting with the Filament message', function (): void {
    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create();

    $this->actingAs($admin)
        ->postJson('/api/admin/patients', [
            'first_name' => 'Nora',
            'last_name' => 'Haddad',
            'date_of_birth' => '1990-01-01',
            'gender' => 'female',
            'phone' => '+96170999888',
            'therapist_id' => EncryptedId::encode((int) $profile->id),
            'is_clinic_patient' => false,
            'is_private_patient' => false,
        ])
        ->assertUnprocessable()
        ->assertJsonPath('errors.is_clinic_patient.0', 'Select at least one practice setting: Clinic patient or Private patient.');
});

it('shows the admin the account booking code once, top level, never per therapist file, and never to a therapist (HUS-90)', function (): void {
    $admin = User::factory()->admin()->create();
    $patient = Patient::factory()->create();
    $code = bookingCodeFor($patient);
    $id = EncryptedId::encode((int) $patient->id);

    $response = $this->actingAs($admin)
        ->getJson('/api/admin/patients/'.rawurlencode($id))
        ->assertOk()
        ->assertJsonPath('data.therapists.0.file_no', $patient->file_no)
        ->assertJsonPath('data.booking_code.value', $code)
        ->assertJsonMissingPath('data.therapists.0.booking_code');
    expect($response->json('data.booking_code'))->toHaveKeys(['value', 'can_regenerate']);

    $therapist = User::query()->findOrFail($patient->therapist_id);
    $this->actingAs($therapist)->getJson('/api/admin/patients/'.rawurlencode($id))->assertForbidden();
});
