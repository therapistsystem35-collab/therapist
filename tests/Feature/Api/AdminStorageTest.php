<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Storage\Models\FileUsage;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

beforeEach(function (): void {
    cache()->forget('admin:storage:stats');
    cache()->forget('admin:storage:therapists_usage');
});

it('lists storage usage for an admin', function (): void {
    $admin = User::factory()->admin()->create();
    $visible = User::factory()->therapist()->create([
        'first_name' => 'Storage',
        'last_name' => 'Visible',
        'email' => 'storage.visible@example.com',
    ]);
    $hidden = User::factory()->therapist()->create([
        'first_name' => 'Storage',
        'last_name' => 'Hidden',
        'email' => 'storage.hidden@example.com',
    ]);
    $profile = TherapistProfile::factory()->create(['user_id' => $visible->id]);
    TherapistProfile::factory()->create(['user_id' => $hidden->id]);
    FileUsage::factory()->create([
        'user_id' => $visible->id,
        'uploaded_by' => $visible->id,
        'file_size' => 2048,
    ]);

    $response = $this->actingAs($admin)
        ->getJson('/api/admin/storage')
        ->assertOk()
        ->assertJsonPath('data.total_therapists', 2)
        ->assertJsonPath('data.total_used_label', '2.0 KB')
        ->assertJsonPath('data.near_limit_count', 0)
        ->assertJsonPath('data.at_limit_count', 0);

    $rows = collect($response->json('data.therapists'));
    $match = $rows->firstWhere('name', 'Storage Visible');

    expect($match)->not->toBeNull()
        ->and($match['id'])->toBeString()
        ->and(EncryptedId::decode($match['id']))->toBe((int) $profile->id)
        ->and($match['email'])->toBe('storage.visible@example.com')
        ->and($match['file_count'])->toBe(1)
        ->and($match['used_label'])->toBe('2.0 KB')
        ->and($match['quota_label'])->toBe('5 GB')
        ->and($match['initial'])->toBe('S')
        ->and($match)->not->toHaveKey('phone');

    $this->actingAs($admin)
        ->getJson('/api/admin/storage?search=storage.hidden@example.com')
        ->assertOk()
        ->assertJsonPath('data.therapists.0.name', 'Storage Hidden')
        ->assertJsonCount(1, 'data.therapists');
});

it('refuses the storage overview to a therapist', function (): void {
    $therapist = User::factory()->therapist()->create();

    $this->actingAs($therapist)
        ->getJson('/api/admin/storage')
        ->assertForbidden();
});

it('redirects the storage page to the react preview', function (): void {
    config(['theralink.react_preview' => true]);
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get('/admin-dashboard/storage')
        ->assertRedirect('/next/admin-dashboard/storage');
});
