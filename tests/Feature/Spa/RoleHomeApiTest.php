<?php

declare(strict_types=1);

use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

it('requires authentication for role home endpoints', function (): void {
    $this->getJson('/api/admin/home')->assertUnauthorized();
    $this->getJson('/api/physio/home')->assertUnauthorized();
    $this->getJson('/api/patient/home')->assertUnauthorized();
});

it('returns admin home stats for admins only', function (): void {
    $admin = User::factory()->admin()->create(['is_active' => true]);
    $therapist = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->addDays(30),
    ]);

    $this->actingAs($therapist)
        ->getJson('/api/admin/home')
        ->assertForbidden();

    $this->actingAs($admin)
        ->getJson('/api/admin/home')
        ->assertOk()
        ->assertJsonStructure([
            'therapists' => ['total', 'active', 'expiring_soon'],
            'patients' => ['total', 'active', 'disabled'],
            'subscriptions' => ['active_count', 'expiring_seven_days'],
            'attention' => [
                'expired_subscriptions',
                'payment_alerts',
                'high_storage_users',
                'pending_activations',
            ],
        ]);
});

it('returns physio home stats for therapists only', function (): void {
    $admin = User::factory()->admin()->create(['is_active' => true]);
    $therapist = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->addDays(30),
    ]);
    Patient::factory()->create(['therapist_id' => $therapist->id]);

    $this->actingAs($admin)
        ->getJson('/api/physio/home')
        ->assertForbidden();

    $this->actingAs($therapist)
        ->getJson('/api/physio/home')
        ->assertOk()
        ->assertJsonStructure([
            'open_cases',
            'appointments' => ['today', 'remaining_week', 'missed_week'],
        ]);
});

it('returns patient home for patients only', function (): void {
    $patient = User::factory()->patient()->create(['is_active' => true]);
    $admin = User::factory()->admin()->create(['is_active' => true]);

    $this->actingAs($admin)
        ->getJson('/api/patient/home')
        ->assertForbidden();

    $this->actingAs($patient)
        ->getJson('/api/patient/home')
        ->assertOk()
        ->assertJsonPath('data.user.id', $patient->id)
        ->assertJsonStructure([
            'data' => ['user', 'stats', 'relationships', 'pending_access', 'care_team_notices'],
        ]);
});
