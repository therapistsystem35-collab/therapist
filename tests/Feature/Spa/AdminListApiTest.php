<?php

declare(strict_types=1);

use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

it('requires authentication for admin list endpoints', function (): void {
    $this->getJson('/api/admin/therapists')->assertUnauthorized();
    $this->getJson('/api/admin/patients')->assertUnauthorized();
});

it('forbids therapists from admin list endpoints', function (): void {
    $therapist = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->addDays(30),
    ]);

    $this->actingAs($therapist)->getJson('/api/admin/therapists')->assertForbidden();
    $this->actingAs($therapist)->getJson('/api/admin/patients')->assertForbidden();
});

it('lists therapists for admins with encrypted ids', function (): void {
    $admin = User::factory()->admin()->create(['is_active' => true]);
    $therapist = User::factory()->therapist()->create([
        'is_active' => true,
        'first_name' => 'BatchB',
        'last_name' => 'Therapist',
    ]);
    $profile = TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->addDays(30),
    ]);

    $response = $this->actingAs($admin)
        ->getJson('/api/admin/therapists?search=BatchB')
        ->assertOk()
        ->assertJsonPath('meta.filters.search', 'BatchB')
        ->assertJsonStructure([
            'data' => [
                ['id', 'name', 'email', 'phone', 'is_active', 'plan_name', 'subscription_active'],
            ],
            'meta' => ['page', 'per_page', 'total', 'last_page', 'filters'],
        ])
        ->assertJsonMissingPath('meta.plan_options');

    expect($response->json('data.0.id'))->toBeString()->not->toBe((string) $profile->id);
    expect($response->json('data.0.name'))->toContain('BatchB');
});

it('lists active plan options for admin therapist filters', function (): void {
    $admin = User::factory()->admin()->create(['is_active' => true]);

    $this->actingAs($admin)
        ->getJson('/api/admin/plans')
        ->assertOk()
        ->assertJsonStructure(['data']);
});

it('lists patients for admins with encrypted patient ids', function (): void {
    $admin = User::factory()->admin()->create(['is_active' => true]);
    $therapist = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->addDays(30),
    ]);

    $patientUser = User::factory()->patient()->create([
        'is_active' => true,
        'first_name' => 'BatchB',
        'last_name' => 'Patient',
    ]);
    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapist->id,
    ]);

    $response = $this->actingAs($admin)
        ->getJson('/api/admin/patients?search=BatchB')
        ->assertOk()
        ->assertJsonPath('meta.filters.search', 'BatchB')
        ->assertJsonCount(1, 'data');

    expect($response->json('data.0.id'))->toBeString()->not->toBe((string) $patient->id);
    expect($response->json('data.0.name'))->toContain('BatchB');
    expect($response->json('data.0.therapist_name'))->not->toBeEmpty();
});
