<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Support\AdminExerciseLibraryStatsCache;
use App\Domains\Users\Models\User;

beforeEach(function (): void {
    $this->withoutVite();
    AdminExerciseLibraryStatsCache::forget();
});

it('lists exercises for an admin and hides numeric ids', function (): void {
    $admin = User::factory()->admin()->create();
    $exercise = Exercise::query()->create([
        'user_id' => $admin->id,
        'name' => 'Bridge',
        'is_default' => true,
        'is_active' => true,
    ]);

    $response = $this->actingAs($admin)
        ->getJson('/api/admin/exercises')
        ->assertOk()
        ->assertJsonPath('data.0.name', 'Bridge')
        ->assertJsonPath('stats.total', 1);

    expect($response->json('data.0.id'))->toBeString()
        ->and(EncryptedId::decode($response->json('data.0.id')))->toBe((int) $exercise->id)
        ->and($response->json('data.0'))->not->toHaveKey('user_id');
});

it('refuses the exercise library to a therapist', function (): void {
    $therapist = User::factory()->therapist()->create();

    $this->actingAs($therapist)
        ->getJson('/api/admin/exercises')
        ->assertForbidden();
});

it('shows an exercise', function (): void {
    $admin = User::factory()->admin()->create();
    $exercise = Exercise::query()->create([
        'user_id' => $admin->id,
        'name' => 'Clam shell',
        'is_default' => false,
        'is_active' => true,
    ]);
    $id = EncryptedId::encode((int) $exercise->id);

    $this->actingAs($admin)
        ->getJson('/api/admin/exercises/'.rawurlencode($id))
        ->assertOk()
        ->assertJsonPath('data.name', 'Clam shell')
        ->assertJsonPath('data.edit.name', 'Clam shell')
        ->assertJsonMissingPath('data.user_id');
});

it('rejects an exercise create with no name', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->postJson('/api/admin/exercises', ['creater_type' => 'me', 'is_active' => true])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name']);
});

it('rejects an import range that runs backwards', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->postJson('/api/admin/exercise-library-import', [
            'from_source_id' => 8,
            'to_source_id' => 2,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['to_source_id']);
});

it('counts exercises that a wipe can delete', function (): void {
    $admin = User::factory()->admin()->create();
    Exercise::query()->create([
        'user_id' => $admin->id,
        'name' => 'Wipable',
        'is_default' => true,
        'is_active' => true,
    ]);

    $this->actingAs($admin)
        ->getJson('/api/admin/exercise-library-import/wipe-preview?wipe_all=1')
        ->assertOk()
        ->assertJsonPath('data.count', 1);
});

it('redirects the exercise pages to the react preview', function (): void {
    config(['theralink.react_preview' => true]);
    $admin = User::factory()->admin()->create();
    $exercise = Exercise::query()->create([
        'user_id' => $admin->id,
        'name' => 'Redirected',
        'is_default' => true,
        'is_active' => true,
    ]);

    $this->actingAs($admin)
        ->get('/admin-dashboard/exercises')
        ->assertRedirect('/next/admin-dashboard/exercises');

    $this->actingAs($admin)
        ->get('/admin-dashboard/exercise-library-import')
        ->assertRedirect('/next/admin-dashboard/exercise-library-import');

    $details = $this->actingAs($admin)
        ->get('/admin-dashboard/exercise-details?exercise_id='.$exercise->id);

    $details->assertRedirect();
    $target = (string) $details->headers->get('Location');
    expect(parse_url($target, PHP_URL_PATH))->toBe('/next/admin-dashboard/exercise-details');
    parse_str((string) parse_url($target, PHP_URL_QUERY), $query);
    expect(EncryptedId::decode((string) $query['exercise']))->toBe((int) $exercise->id);
});
