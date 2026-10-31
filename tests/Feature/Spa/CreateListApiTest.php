<?php

declare(strict_types=1);

use App\Domains\Patients\Models\Patient;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Core\Support\EncryptedId;

it('creates a physio patient via api', function (): void {
    $therapist = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->addDays(30),
    ]);

    $phone = '+96170'.random_int(100000, 999999);

    $response = $this->actingAs($therapist)
        ->postJson('/api/physio/patients', [
            'first_name' => 'Spa',
            'last_name' => 'Create',
            'phone' => $phone,
            'is_clinic_patient' => true,
        ])
        ->assertCreated()
        ->assertJsonStructure(['data' => ['id', 'name', 'phone']]);

    expect($response->json('data.name'))->toContain('Spa');
    expect(Patient::query()->where('therapist_id', $therapist->id)->count())->toBe(1);
});

it('creates an admin therapist via api', function (): void {
    $admin = User::factory()->admin()->create(['is_active' => true]);
    $plan = SubscriptionPlan::query()->where('is_active', true)->first()
        ?? SubscriptionPlan::factory()->create(['is_active' => true]);

    $phone = '+96171'.random_int(100000, 999999);

    $this->actingAs($admin)
        ->postJson('/api/admin/therapists', [
            'first_name' => 'Spa',
            'last_name' => 'Therapist',
            'phone' => $phone,
            'email' => 'spa.therapist.create.'.uniqid().'@theralink.test',
            'plan_id' => $plan->id,
            'duration_months' => 1,
        ])
        ->assertCreated()
        ->assertJsonStructure(['data' => ['id', 'name', 'phone']]);

    expect(User::query()->where('phone', $phone)->exists())->toBeTrue();
});

it('creates an admin patient linked to a therapist via api', function (): void {
    $admin = User::factory()->admin()->create(['is_active' => true]);
    $therapist = User::factory()->therapist()->create(['is_active' => true]);
    $profile = TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->addDays(30),
    ]);

    $phone = '+96176'.random_int(100000, 999999);

    $this->actingAs($admin)
        ->postJson('/api/admin/patients', [
            'first_name' => 'Spa',
            'last_name' => 'AdminPatient',
            'phone' => $phone,
            'date_of_birth' => '1990-05-05',
            'gender' => 'female',
            'therapist_id' => EncryptedId::encode((int) $profile->id),
            'is_clinic_patient' => true,
        ])
        ->assertCreated()
        ->assertJsonStructure(['data' => ['id', 'name', 'therapist_name']]);

    expect(Patient::query()->where('therapist_id', $therapist->id)->count())->toBe(1);
});

it('forbids therapists from creating admin therapists', function (): void {
    $therapist = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->addDays(30),
    ]);

    $this->actingAs($therapist)
        ->postJson('/api/admin/therapists', [
            'first_name' => 'Nope',
            'last_name' => 'Nope',
            'phone' => '+96170111111',
            'plan_id' => 1,
            'duration_months' => 1,
        ])
        ->assertForbidden();
});
