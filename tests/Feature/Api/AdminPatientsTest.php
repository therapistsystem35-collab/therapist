<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\AdminPatientService;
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
                'portal' => ['badge', 'can_send', 'phone'],
                'edit' => ['first_name', 'last_name', 'middle_name', 'date_of_birth', 'gender', 'email', 'phone', 'nationality', 'blood_type', 'address'],
                'guardians' => [['id', 'name', 'phone_display', 'relationship', 'edit' => ['first_name', 'last_name', 'phone', 'relationship']]],
                'phone_countries',
                'blood_types',
            ],
        ])
        ->assertJsonPath('data.file_no', $patient->file_no)
        ->assertJsonPath('data.is_active', true);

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
