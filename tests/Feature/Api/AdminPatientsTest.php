<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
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
    $id = EncryptedId::encode((int) $patient->id);

    $this->actingAs($admin)
        ->getJson('/api/admin/patients/'.rawurlencode($id))
        ->assertOk()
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

it('redirects the patients page to the react preview', function (): void {
    config(['theralink.react_preview' => true]);
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get('/admin-dashboard/patients')
        ->assertRedirect('/next/admin-dashboard/patients');
});
