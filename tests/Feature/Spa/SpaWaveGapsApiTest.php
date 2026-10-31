<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Models\Patient;
use App\Domains\Settings\Models\AdminSetting;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

it('requires auth for wave1 settings and device endpoints', function (): void {
    $this->getJson('/api/physio/settings/locations')->assertUnauthorized();
    $this->getJson('/api/me/devices')->assertUnauthorized();
    $this->getJson('/api/patient/settings/portal')->assertUnauthorized();
    $this->getJson('/api/admin/ops/settings')->assertUnauthorized();
});

it('lists and creates physio locations for the acting therapist', function (): void {
    $therapist = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->addDays(30),
    ]);

    $this->actingAs($therapist)
        ->getJson('/api/physio/settings/locations')
        ->assertOk()
        ->assertJsonStructure(['data']);

    $this->actingAs($therapist)
        ->postJson('/api/physio/settings/locations', [
            'name' => 'Main clinic',
            'address' => 'Beirut',
            'is_default' => true,
        ])
        ->assertCreated()
        ->assertJsonPath('data.name', 'Main clinic');

    expect(TherapistLocation::query()->where('name', 'Main clinic')->exists())->toBeTrue();
});

it('updates physio reminder timing settings', function (): void {
    $therapist = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->addDays(30),
        'reminder_mode' => 'relative',
    ]);

    $this->actingAs($therapist)
        ->patchJson('/api/physio/settings/reminders', [
            'reminder_mode' => 'fixed_time',
            'reminder_time' => '09:30',
        ])
        ->assertOk();
});

it('lists transaction categories for income management', function (): void {
    $therapist = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->addDays(30),
    ]);

    $this->actingAs($therapist)
        ->getJson('/api/physio/transaction-categories?type=income')
        ->assertOk()
        ->assertJsonStructure(['data']);
});

it('returns subscription billing history for the therapist', function (): void {
    $therapist = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->addDays(30),
    ]);

    $this->actingAs($therapist)
        ->getJson('/api/physio/subscription/history')
        ->assertOk()
        ->assertJsonStructure(['data', 'meta']);
});

it('returns patient portal settings for guardian and reminders', function (): void {
    $patientUser = User::factory()->patient()->create(['is_active' => true]);
    Patient::factory()->create([
        'user_id' => $patientUser->id,
        'appointment_reminders_enabled' => true,
    ]);

    $this->actingAs($patientUser)
        ->getJson('/api/patient/settings/portal')
        ->assertOk()
        ->assertJsonStructure(['data' => ['guardian_links', 'reminder_targets']]);
});

it('shows admin therapist detail for admins', function (): void {
    $admin = User::factory()->admin()->create(['is_active' => true]);
    $therapist = User::factory()->therapist()->create(['is_active' => true]);
    $profile = TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->addDays(30),
    ]);

    $this->actingAs($admin)
        ->getJson('/api/admin/therapists/'.EncryptedId::encode((int) $profile->id))
        ->assertOk()
        ->assertJsonStructure(['data' => ['id', 'name']]);
});

it('lists wave2 exercise library and templates for physio', function (): void {
    $therapist = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->addDays(30),
    ]);

    $this->actingAs($therapist)
        ->getJson('/api/physio/exercises')
        ->assertOk();

    $this->actingAs($therapist)
        ->getJson('/api/physio/templates')
        ->assertOk()
        ->assertJsonStructure(['data']);
});

it('reads and updates admin platform settings via ops api', function (): void {
    $admin = User::factory()->admin()->create(['is_active' => true]);
    AdminSetting::query()->firstOrCreate([], [
        'maintenance_mode' => false,
        'plans_purchase_enabled' => true,
        'waiting_list_enabled' => true,
        'whatsapp_reminders_enabled' => true,
        'payment_reminder' => false,
        'expiry_reminders' => false,
        'activation_sends_per_therapist_per_hour' => 30,
        'activation_sends_per_patient_per_15min' => 3,
    ]);

    $this->actingAs($admin)
        ->getJson('/api/admin/ops/settings')
        ->assertOk()
        ->assertJsonStructure(['data' => ['maintenance_mode']]);

    $this->actingAs($admin)
        ->patchJson('/api/admin/ops/settings', [
            'group' => 'general',
            'payload' => [
                'maintenance_mode' => false,
                'plans_purchase_enabled' => true,
                'waiting_list_enabled' => true,
                'whatsapp_reminders_enabled' => true,
            ],
        ])
        ->assertOk();
});

it('updates the authenticated user password', function (): void {
    $user = User::factory()->therapist()->create([
        'is_active' => true,
        'password' => 'password',
    ]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'subscription_ends_at' => now()->addDays(30),
    ]);

    $this->actingAs($user)
        ->putJson('/api/me/password', [
            'current_password' => 'password',
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])
        ->assertOk();
});
