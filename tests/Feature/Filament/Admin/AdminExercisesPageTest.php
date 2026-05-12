<?php

declare(strict_types=1);

use App\Domains\Exercises\Models\Exercise;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\Exercises;
use Livewire\Livewire;

it('allows admins to create an exercise from the admin exercises page', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(Exercises::class)
        ->call('createExercise', [
            'name' => 'Platform Neutral Row',
            'desc' => 'Scapular stability.',
            'instructions' => 'Slow eccentric.',
            'target_munscle' => 'Rhomboids',
            'body_area' => 'Shoulder',
            'difficulety_klevel' => 'Intermediate',
            'equipment_needed' => 'Cable',
            'is_active' => true,
            'is_default' => false,
        ]);

    $row = Exercise::query()->where('name', 'Platform Neutral Row')->first();

    expect($row)->not->toBeNull()
        ->and((bool) $row->is_active)->toBeTrue()
        ->and((bool) $row->is_default)->toBeFalse()
        ->and($row->body_area)->toBe('Shoulder')
        ->and($row->difficulety_klevel)->toBe('Intermediate');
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
        'difficulety_klevel' => 'Beginner',
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => true,
    ]);

    Livewire::test(Exercises::class)
        ->call('updateExercise', (int) $row->getKey(), [
            'name' => 'Updated Movement',
            'desc' => 'New description',
            'instructions' => 'Brace core.',
            'target_munscle' => 'Quadriceps',
            'body_area' => 'Knee',
            'difficulety_klevel' => 'Advanced',
            'equipment_needed' => 'Band',
            'is_active' => false,
            'is_default' => false,
        ]);

    $row->refresh();

    expect($row->name)->toBe('Updated Movement')
        ->and($row->desc)->toBe('New description')
        ->and((bool) $row->is_active)->toBeFalse()
        ->and((bool) $row->is_default)->toBeFalse()
        ->and($row->equipment_needed)->toBe('Band');
});

it('does not create an exercise when admin validation fails', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(Exercises::class)
        ->call('createExercise', [
            'name' => '',
            'desc' => 'Missing name',
            'instructions' => null,
            'target_munscle' => null,
            'body_area' => null,
            'difficulety_klevel' => null,
            'equipment_needed' => null,
            'is_active' => true,
            'is_default' => true,
        ]);

    expect(Exercise::query()->where('desc', 'Missing name')->exists())->toBeFalse();
});

it('rejects names exceeding the admin name length limit', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $longName = str_repeat('A', 121);

    Livewire::test(Exercises::class)
        ->call('createExercise', [
            'name' => $longName,
            'desc' => null,
            'instructions' => null,
            'target_munscle' => null,
            'body_area' => null,
            'difficulety_klevel' => null,
            'equipment_needed' => null,
            'is_active' => true,
            'is_default' => true,
        ]);

    expect(Exercise::query()->where('name', $longName)->exists())->toBeFalse();
});

it('rejects descriptions exceeding the admin description length limit', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $longDesc = str_repeat('d', 1001);

    Livewire::test(Exercises::class)
        ->call('createExercise', [
            'name' => 'Valid Name For Long Desc',
            'desc' => $longDesc,
            'instructions' => null,
            'target_munscle' => null,
            'body_area' => null,
            'difficulety_klevel' => null,
            'equipment_needed' => null,
            'is_active' => true,
            'is_default' => true,
        ]);

    expect(Exercise::query()->where('name', 'Valid Name For Long Desc')->exists())->toBeFalse();
});

it('stores Not specified select values as null when creating an exercise', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(Exercises::class)
        ->call('createExercise', [
            'name' => 'Bilateral Stance Hold',
            'desc' => null,
            'instructions' => null,
            'target_munscle' => 'Not specified',
            'body_area' => 'Not specified',
            'difficulety_klevel' => 'Not specified',
            'equipment_needed' => '',
            'is_active' => true,
            'is_default' => true,
        ]);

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
        'difficulety_klevel' => 'Beginner',
        'equipment_needed' => 'Band',
        'is_active' => true,
        'is_default' => true,
    ]);

    Livewire::test(Exercises::class)
        ->call('updateExercise', (int) $row->getKey(), [
            'name' => 'Seed Movement',
            'desc' => null,
            'instructions' => null,
            'target_munscle' => 'Not specified',
            'body_area' => 'Not specified',
            'difficulety_klevel' => 'Not specified',
            'equipment_needed' => '',
            'is_active' => true,
            'is_default' => true,
        ]);

    $row->refresh();

    expect($row->target_munscle)->toBeNull()
        ->and($row->body_area)->toBeNull()
        ->and($row->difficulety_klevel)->toBeNull()
        ->and($row->equipment_needed)->toBeNull();
});
