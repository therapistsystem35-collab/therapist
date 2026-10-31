<?php

declare(strict_types=1);

use App\Domains\Notifications\Models\Notification;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

it('requires authentication for profile and notifications endpoints', function (): void {
    $this->getJson('/api/me/profile')->assertUnauthorized();
    $this->patchJson('/api/me/profile', [])->assertUnauthorized();
    $this->getJson('/api/notifications')->assertUnauthorized();
    $this->getJson('/api/notifications/unread-count')->assertUnauthorized();
});

it('lists notifications and marks them read for the acting user', function (): void {
    $therapist = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->addDays(30),
    ]);

    $mine = Notification::factory()->unread()->create([
        'to_user_id' => $therapist->id,
        'user_id' => $therapist->id,
        'title' => 'Your alert',
        'body' => 'Something happened',
        'message' => 'Something happened',
    ]);
    Notification::factory()->unread()->create([
        'to_user_id' => User::factory()->therapist()->create()->id,
        'title' => 'Someone else',
    ]);

    $this->actingAs($therapist)
        ->getJson('/api/notifications')
        ->assertOk()
        ->assertJsonPath('meta.global_unread', 1)
        ->assertJsonFragment(['title' => 'Your alert'])
        ->assertJsonMissing(['title' => 'Someone else']);

    $this->actingAs($therapist)
        ->getJson('/api/notifications/unread-count')
        ->assertOk()
        ->assertJsonPath('unread_count', 1);

    $this->actingAs($therapist)
        ->postJson("/api/notifications/{$mine->id}/read")
        ->assertOk()
        ->assertJsonPath('unread_count', 0);

    expect($mine->fresh()->read_at)->not->toBeNull();
});

it('marks all notifications as read', function (): void {
    $admin = User::factory()->admin()->create(['is_active' => true]);

    Notification::factory()->unread()->count(2)->create([
        'to_user_id' => $admin->id,
        'user_id' => $admin->id,
    ]);

    $this->actingAs($admin)
        ->postJson('/api/notifications/mark-all-read')
        ->assertOk()
        ->assertJsonPath('unread_count', 0);

    $this->actingAs($admin)
        ->getJson('/api/notifications/unread-count')
        ->assertOk()
        ->assertJsonPath('unread_count', 0);
});

it('returns and updates therapist profile identity', function (): void {
    $therapist = User::factory()->therapist()->create([
        'is_active' => true,
        'first_name' => 'Alex',
        'last_name' => 'Rivera',
        'email' => 'alex.rivera@example.com',
        'phone' => '+96171111111',
        'gender' => 'male',
    ]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->addDays(14),
        'timezone' => 'Asia/Beirut',
        'currency' => 'USD',
        'lbp_rate' => 89000,
    ]);

    $this->actingAs($therapist)
        ->getJson('/api/me/profile')
        ->assertOk()
        ->assertJsonPath('data.first_name', 'Alex')
        ->assertJsonPath('data.practice.timezone', 'Asia/Beirut');

    $this->actingAs($therapist)
        ->patchJson('/api/me/profile', [
            'first_name' => 'Alexa',
            'middle_name' => '',
            'last_name' => 'Rivera',
            'email' => 'alexa.rivera@example.com',
            'phone' => '+96171111111',
            'gender' => 'female',
        ])
        ->assertOk()
        ->assertJsonPath('data.first_name', 'Alexa')
        ->assertJsonPath('data.email', 'alexa.rivera@example.com')
        ->assertJsonPath('data.gender', 'female');
});

it('updates admin profile email and phone only', function (): void {
    $admin = User::factory()->admin()->create([
        'is_active' => true,
        'email' => 'admin@example.com',
        'phone' => '+96170000000',
    ]);

    $this->actingAs($admin)
        ->patchJson('/api/me/profile', [
            'email' => 'admin.new@example.com',
            'phone' => '+96170000001',
        ])
        ->assertOk()
        ->assertJsonPath('data.email', 'admin.new@example.com')
        ->assertJsonPath('data.phone', '+96170000001');
});

it('updates physio practice timezone and currency', function (): void {
    $therapist = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->addDays(30),
        'timezone' => 'Asia/Beirut',
        'currency' => 'USD',
        'lbp_rate' => 89000,
    ]);

    $this->actingAs($therapist)
        ->getJson('/api/physio/settings/practice')
        ->assertOk()
        ->assertJsonPath('data.timezone', 'Asia/Beirut')
        ->assertJsonStructure(['meta' => ['timezone_options', 'currency_options']]);

    $this->actingAs($therapist)
        ->patchJson('/api/physio/settings/timezone', ['timezone' => 'Europe/Berlin'])
        ->assertOk()
        ->assertJsonPath('data.timezone', 'Europe/Berlin');

    $this->actingAs($therapist)
        ->patchJson('/api/physio/settings/currency', [
            'currency' => 'LBP',
            'lbp_rate' => 91500,
        ])
        ->assertOk()
        ->assertJsonPath('data.currency', 'LBP')
        ->assertJsonPath('data.lbp_rate', 91500);
});

it('returns physio subscription status', function (): void {
    $therapist = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->addDays(10),
    ]);

    $this->actingAs($therapist)
        ->getJson('/api/physio/subscription')
        ->assertOk()
        ->assertJsonPath('data.active', true)
        ->assertJsonStructure(['data' => ['subscription_ends_at', 'days_remaining', 'manage_url']]);
});

it('forbids physio settings for non-therapists', function (): void {
    $admin = User::factory()->admin()->create(['is_active' => true]);

    $this->actingAs($admin)
        ->getJson('/api/physio/settings/practice')
        ->assertForbidden();
});
