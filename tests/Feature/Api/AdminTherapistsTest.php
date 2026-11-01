<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

beforeEach(function (): void {
    $this->withoutVite();
});

it('lists therapists for an admin and hides numeric ids', function (): void {
    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create();
    $profile->load('user');

    $response = $this->actingAs($admin)
        ->getJson('/api/admin/therapists')
        ->assertOk()
        ->assertJsonPath('stats.total', 1)
        ->assertJsonPath('data.0.email', $profile->user->email);

    $id = $response->json('data.0.id');

    expect($id)->toBeString()
        ->and(EncryptedId::decode($id))->toBe((int) $profile->id)
        ->and($response->json('data.0'))->not->toHaveKey('user_id');
});

it('refuses the therapist directory to a therapist', function (): void {
    $therapist = User::factory()->therapist()->create();

    $this->actingAs($therapist)
        ->getJson('/api/admin/therapists')
        ->assertForbidden();
});

it('shows a therapist and toggles the account', function (): void {
    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create();
    $id = EncryptedId::encode((int) $profile->id);

    $this->actingAs($admin)
        ->getJson('/api/admin/therapists/'.$id)
        ->assertOk()
        ->assertJsonPath('data.email', $profile->user->email)
        ->assertJsonPath('data.is_active', true);

    $this->actingAs($admin)
        ->patchJson('/api/admin/therapists/'.$id.'/active', ['is_active' => false])
        ->assertOk()
        ->assertJsonPath('data.is_active', false);

    expect($profile->user->fresh()->is_active)->toBeFalse();
});

it('rejects a therapist create with no plan', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->postJson('/api/admin/therapists', [
            'first_name' => 'Nora',
            'last_name' => 'Haddad',
            'phone' => '+96170111222',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['plan_id']);
});

it('redirects the therapists page to the react preview', function (): void {
    config(['theralink.react_preview' => true]);
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get('/admin-dashboard/therapists')
        ->assertRedirect('/next/admin-dashboard/therapists');
});
