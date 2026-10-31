<?php

declare(strict_types=1);

use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

it('requires authentication for the physio patients api', function (): void {
    $this->getJson('/api/physio/patients')->assertUnauthorized();
});

it('forbids admins from the physio patients api', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->getJson('/api/physio/patients')
        ->assertForbidden();
});

it('lists only the authenticated therapist patients with encrypted ids', function (): void {
    $therapist = User::factory()->therapist()->create([
        'is_active' => true,
    ]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->addDays(30),
    ]);

    $other = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $other->id,
        'subscription_ends_at' => now()->addDays(30),
    ]);

    $owned = Patient::factory()->create(['therapist_id' => $therapist->id]);
    Patient::factory()->create(['therapist_id' => $other->id]);

    $response = $this->actingAs($therapist)
        ->getJson('/api/physio/patients')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonCount(1, 'data');

    $id = $response->json('data.0.id');
    expect($id)->toBeString()->not->toBe((string) $owned->id);
    expect($response->json('data.0.name'))->toBe($owned->fullName());
});

it('applies search with a two-character minimum', function (): void {
    $therapist = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->addDays(30),
    ]);

    $matchUser = User::factory()->patient()->create([
        'first_name' => 'Zelda',
        'last_name' => 'Searchable',
        'phone' => '+96171111111',
    ]);
    $otherUser = User::factory()->patient()->create([
        'first_name' => 'Other',
        'last_name' => 'Patient',
        'phone' => '+96172222222',
    ]);

    Patient::factory()->create([
        'user_id' => $matchUser->id,
        'therapist_id' => $therapist->id,
    ]);
    Patient::factory()->create([
        'user_id' => $otherUser->id,
        'therapist_id' => $therapist->id,
    ]);

    $this->actingAs($therapist)
        ->getJson('/api/physio/patients?search=z')
        ->assertOk()
        ->assertJsonPath('meta.total', 2);

    $this->actingAs($therapist)
        ->getJson('/api/physio/patients?search=zelda')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.name', $matchUser->fullName());
});

it('skips the total count when with_total is false', function (): void {
    $therapist = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->addDays(30),
    ]);
    Patient::factory()->create(['therapist_id' => $therapist->id]);

    $this->actingAs($therapist)
        ->getJson('/api/physio/patients?with_total=0')
        ->assertOk()
        ->assertJsonPath('meta.total', null)
        ->assertJsonCount(1, 'data');
});

it('filters physio patients by case status', function (): void {
    $therapist = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->addDays(30),
    ]);

    Patient::factory()->create(['therapist_id' => $therapist->id]);

    $this->actingAs($therapist)
        ->getJson('/api/physio/patients?case=open')
        ->assertOk()
        ->assertJsonPath('meta.filters.case', 'open');
});
