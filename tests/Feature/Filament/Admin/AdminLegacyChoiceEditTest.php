<?php

declare(strict_types=1);

use App\Domains\Exercises\Models\Exercise;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\ExerciseDetails;
use App\Filament\Admin\Pages\Exercises;
use Livewire\Livewire;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

dataset('adminLegacyChoices', [
    'target_munscle' => ['target_munscle', 'shoulders', 'quadriceps'],
    'target_munscle casing' => ['target_munscle', 'Rhomboids', 'rhomboids'],
    'difficulety_klevel' => ['difficulety_klevel', 'novice', 'advanced'],
]);

function adminLegacyExercise(string $column, string $legacy): Exercise
{
    return Exercise::query()->create([
        'name' => 'Admin Legacy',
        'desc' => 'Original',
        'video_url' => 'https://example.com/admin-keep',
        'target_munscle' => 'quadriceps',
        'body_area' => 'knee',
        'difficulety_klevel' => 'beginner',
        $column => $legacy,
        'is_active' => true,
        'is_default' => true,
    ]);
}

it('keeps a stored off-catalog choice when the admin library edit changes another field', function (string $column, string $legacy): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);
    $row = adminLegacyExercise($column, $legacy);

    Livewire::test(Exercises::class)
        ->set('editingExerciseId', (int) $row->getKey())
        ->set('editData', adminExerciseFormPayload([
            'name' => 'Admin Legacy',
            'desc' => 'Only the description changed',
            'target_munscle' => $row->target_munscle,
            'body_area' => $row->body_area,
            'difficulety_klevel' => $row->difficulety_klevel,
        ]))
        ->call('updateExercise')
        ->assertHasNoErrors();

    $row->refresh();

    expect($row->desc)->toBe('Only the description changed')
        ->and($row->getAttribute($column))->toBe($legacy)
        ->and($row->video_url)->toBe('https://example.com/admin-keep');
})->with('adminLegacyChoices');

it('keeps a stored off-catalog choice when the admin details edit changes another field', function (string $column, string $legacy): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);
    $row = adminLegacyExercise($column, $legacy);

    Livewire::withQueryParams(['exercise_id' => (string) $row->getKey()])
        ->test(ExerciseDetails::class)
        ->set('editData.desc', 'Edited from details')
        ->call('updateExercise')
        ->assertHasNoErrors();

    $row->refresh();

    expect($row->desc)->toBe('Edited from details')
        ->and($row->getAttribute($column))->toBe($legacy);
})->with('adminLegacyChoices');

it('lets an admin change a legacy choice to a catalog value', function (string $column, string $legacy, string $catalog): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);
    $row = adminLegacyExercise($column, $legacy);

    Livewire::test(Exercises::class)
        ->set('editingExerciseId', (int) $row->getKey())
        ->set('editData', adminExerciseFormPayload([
            'name' => 'Admin Legacy',
            'target_munscle' => $row->target_munscle,
            'body_area' => $row->body_area,
            'difficulety_klevel' => $row->difficulety_klevel,
            $column => $catalog,
        ]))
        ->call('updateExercise')
        ->assertHasNoErrors();

    expect($row->fresh()->getAttribute($column))->toBe($catalog);
})->with('adminLegacyChoices');

it('rejects an admin off-catalog value that differs from the stored one', function (string $column, string $legacy): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);
    $row = adminLegacyExercise($column, $legacy);

    Livewire::test(Exercises::class)
        ->set('editingExerciseId', (int) $row->getKey())
        ->set('editData', adminExerciseFormPayload([
            'name' => 'Admin Legacy',
            'target_munscle' => $row->target_munscle,
            'body_area' => $row->body_area,
            'difficulety_klevel' => $row->difficulety_klevel,
            $column => 'different-off-catalog',
        ]))
        ->call('updateExercise')
        ->assertHasErrors(["editData.{$column}"]);

    expect($row->fresh()->getAttribute($column))->toBe($legacy);
})->with('adminLegacyChoices');
