<?php

declare(strict_types=1);

use App\Domains\Exercises\Models\Exercise;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\Exercises;
use Livewire\Livewire;

it('allows admins to create an exercise from the admin exercises page', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(Exercises::class)
        ->set('createData', adminExerciseFormPayload([
            'name' => 'Platform Neutral Row',
            'desc' => 'Scapular stability.',
            'instructions' => 'Slow eccentric.',
            'target_munscle' => 'rhomboids',
            'body_area' => 'Shoulder',
            'difficulety_klevel' => 'intermediate',
            'equipment_needed' => 'Cable',
            'is_active' => true,
        ]))
        ->call('createExercise');

    $row = Exercise::query()->where('name', 'Platform Neutral Row')->first();

    expect($row)->not->toBeNull()
        ->and((bool) $row->is_active)->toBeTrue()
        ->and((bool) $row->is_default)->toBeTrue()
        ->and($row->body_area)->toBe('Shoulder')
        ->and($row->difficulety_klevel)->toBe('intermediate')
        ->and($row->user_id)->toBe((int) $admin->getKey());
});

it('allows admins to update an exercise from the admin exercises page', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $row = Exercise::query()->create([
        'name' => 'Seed Movement',
        'desc' => 'Old',
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => 'Knee',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => true,
    ]);

    Livewire::test(Exercises::class)
        ->set('editingExerciseId', (int) $row->getKey())
        ->set('editData', adminExerciseFormPayload([
            'name' => 'Updated Movement',
            'desc' => 'New description',
            'instructions' => 'Brace core.',
            'target_munscle' => 'quadriceps',
            'body_area' => 'Knee',
            'difficulety_klevel' => 'advanced',
            'equipment_needed' => 'Band',
            'is_active' => false,
            'is_default' => false,
        ]))
        ->call('updateExercise');

    $row->refresh();

    expect($row->name)->toBe('Updated Movement')
        ->and($row->desc)->toBe('New description')
        ->and((bool) $row->is_active)->toBeFalse()
        ->and((bool) $row->is_default)->toBeTrue()
        ->and($row->equipment_needed)->toBe('Band');
});

it('does not create an exercise when admin validation fails', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(Exercises::class)
        ->set('createData', adminExerciseFormPayload([
            'name' => '',
            'desc' => 'Missing name',
        ]))
        ->call('createExercise');

    expect(Exercise::query()->where('desc', 'Missing name')->exists())->toBeFalse();
});

it('rejects names exceeding the admin name length limit', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $longName = str_repeat('A', 256);

    Livewire::test(Exercises::class)
        ->set('createData', adminExerciseFormPayload(['name' => $longName]))
        ->call('createExercise');

    expect(Exercise::query()->where('name', $longName)->exists())->toBeFalse();
});

it('rejects descriptions exceeding the admin description length limit', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $longDesc = str_repeat('d', 5001);

    Livewire::test(Exercises::class)
        ->set('createData', adminExerciseFormPayload([
            'name' => 'Valid Name For Long Desc',
            'desc' => $longDesc,
        ]))
        ->call('createExercise');

    expect(Exercise::query()->where('name', 'Valid Name For Long Desc')->exists())->toBeFalse();
});

it('stores Not specified select values as null when creating an exercise', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(Exercises::class)
        ->set('createData', adminExerciseFormPayload(['name' => 'Bilateral Stance Hold']))
        ->call('createExercise');

    $row = Exercise::query()->where('name', 'Bilateral Stance Hold')->first();

    expect($row)->not->toBeNull()
        ->and($row->target_munscle)->toBeNull()
        ->and($row->body_area)->toBeNull()
        ->and($row->difficulety_klevel)->toBeNull()
        ->and($row->equipment_needed)->toBeNull();
});

it('maps Not specified select values to null when updating an exercise', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $row = Exercise::query()->create([
        'name' => 'Seed Movement',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => 'Quadriceps',
        'body_area' => 'Knee',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => 'Band',
        'is_active' => true,
        'is_default' => true,
    ]);

    Livewire::test(Exercises::class)
        ->set('editingExerciseId', (int) $row->getKey())
        ->set('editData', adminExerciseFormPayload(['name' => 'Seed Movement']))
        ->call('updateExercise');

    $row->refresh();

    expect($row->target_munscle)->toBeNull()
        ->and($row->body_area)->toBeNull()
        ->and($row->difficulety_klevel)->toBeNull()
        ->and($row->equipment_needed)->toBeNull();
});

it('stores the logged-in admin user_id when creater is me', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(Exercises::class)
        ->set('createData', adminExerciseFormPayload([
            'name' => 'Creater Me Exercise',
            'creater_type' => 'me',
            'creater_me_user_id' => (int) $admin->getKey(),
        ]))
        ->call('createExercise');

    $row = Exercise::query()->where('name', 'Creater Me Exercise')->first();

    expect($row)->not->toBeNull()
        ->and($row->user_id)->toBe((int) $admin->getKey());
});

it('stores the selected therapist user_id when creater is therapist', function (): void {
    $admin = User::factory()->admin()->create();
    $therapistUser = User::factory()->therapist()->create();
    TherapistProfile::factory()->create(['user_id' => $therapistUser->getKey()]);

    $this->actingAs($admin);

    Livewire::test(Exercises::class)
        ->set('createData', adminExerciseFormPayload([
            'name' => 'Creater Therapist Exercise',
            'creater_type' => 'therapist',
            'creater_therapist_user_id' => (string) $therapistUser->getKey(),
        ]))
        ->call('createExercise');

    $row = Exercise::query()->where('name', 'Creater Therapist Exercise')->first();

    expect($row)->not->toBeNull()
        ->and($row->user_id)->toBe((int) $therapistUser->getKey())
        ->and((bool) $row->is_default)->toBeFalse();
});

it('does not create an exercise when therapist creater is missing a therapist id', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(Exercises::class)
        ->set('createData', adminExerciseFormPayload([
            'name' => 'Missing Therapist Creater',
            'creater_type' => 'therapist',
            'creater_therapist_user_id' => '',
        ]))
        ->call('createExercise');

    expect(Exercise::query()->where('name', 'Missing Therapist Creater')->exists())->toBeFalse();
});

it('updates creater to the logged-in admin when editing with creater me', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $row = Exercise::query()->create([
        'name' => 'Owner Switch',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'user_id' => null,
        'is_active' => true,
        'is_default' => true,
    ]);

    Livewire::test(Exercises::class)
        ->set('editingExerciseId', (int) $row->getKey())
        ->set('editData', adminExerciseFormPayload([
            'name' => 'Owner Switch',
            'creater_type' => 'me',
            'creater_me_user_id' => (int) $admin->getKey(),
        ]))
        ->call('updateExercise');

    $row->refresh();

    expect($row->user_id)->toBe((int) $admin->getKey());
});

it('preserves a non-therapist non-admin user_id when updating with creater other', function (): void {
    $admin = User::factory()->admin()->create();
    $other = User::factory()->admin()->create();
    $this->actingAs($admin);

    $row = Exercise::query()->create([
        'name' => 'Orphan Owner',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'user_id' => (int) $other->getKey(),
        'is_active' => true,
        'is_default' => true,
    ]);

    Livewire::test(Exercises::class)
        ->set('editingExerciseId', (int) $row->getKey())
        ->set('editData', adminExerciseFormPayload([
            'name' => 'Orphan Owner Renamed',
            'creater_type' => 'other',
            'creater_other_label' => 'Linked user #'.$other->getKey(),
        ]))
        ->call('updateExercise');

    $row->refresh();

    expect($row->name)->toBe('Orphan Owner Renamed')
        ->and($row->user_id)->toBe((int) $other->getKey());
});

it('paginates admin exercise cards via admin json library api', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    foreach (range(1, 5) as $i) {
        Exercise::query()->create([
            'name' => sprintf('Admin Card %02d', $i),
            'desc' => null,
            'instructions' => null,
            'target_munscle' => null,
            'body_area' => 'knee',
            'difficulety_klevel' => 'beginner',
            'equipment_needed' => null,
            'is_active' => true,
            'is_default' => true,
        ]);
    }

    Exercise::query()->create([
        'name' => 'Admin Shoulder',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => 'shoulder',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => true,
    ]);

    $response = $this->getJson(route('admin.api.exercises', [
        'page' => 1,
        'body_area' => 'knee',
    ]));

    $response->assertOk()
        ->assertJsonPath('meta.total', 5);

    $names = collect($response->json('data'))->pluck('name')->all();

    expect($names)->not->toContain('Admin Shoulder')
        ->and($names)->toContain('Admin Card 01');
});

it('includes admin library stats on unfiltered page one and omits them when filters are active', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Exercise::query()->create([
        'name' => 'Stats Seed',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => 'knee',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => true,
    ]);

    $this->getJson(route('admin.api.exercises', ['page' => 1]))
        ->assertOk()
        ->assertJsonStructure(['stats' => ['total', 'active', 'inactive', 'default_library', 'with_images', 'without_images']]);

    $filtered = $this->getJson(route('admin.api.exercises', [
        'page' => 1,
        'body_area' => 'knee',
    ]));

    $filtered->assertOk();
    expect($filtered->json())->not->toHaveKey('stats');

    $this->getJson(route('admin.api.exercises', [
        'page' => 1,
        'body_area' => 'knee',
        'with_stats' => 1,
    ]))
        ->assertOk()
        ->assertJsonStructure(['stats']);
});

it('loads long edit fields on demand for admin library edit', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $exercise = Exercise::query()->create([
        'name' => 'Edit Fields Drill',
        'desc' => 'Full description body',
        'instructions' => 'Step one then two',
        'video_url' => 'https://example.test/video',
        'target_munscle' => 'quads',
        'body_area' => 'upper legs',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => true,
        'user_id' => $admin->id,
    ]);

    Livewire::test(Exercises::class)
        ->call('loadExerciseEditFields', (int) $exercise->id)
        ->assertReturned(fn (mixed $result): bool => is_array($result)
            && ($result['desc'] ?? null) === 'Full description body'
            && ($result['instructions'] ?? null) === 'Step one then two'
            && ($result['video_url'] ?? null) === 'https://example.test/video');
});
