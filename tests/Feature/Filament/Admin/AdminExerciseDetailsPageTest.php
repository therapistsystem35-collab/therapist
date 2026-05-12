<?php

declare(strict_types=1);

use App\Domains\Exercises\Models\Exercise;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\ExerciseDetails;
use Livewire\Livewire;

it('renders the admin exercise details page with all general info for a default active exercise', function (): void {
    $admin = User::factory()->admin()->create();

    $exercise = Exercise::query()->create([
        'name' => 'Lateral Band Walk',
        'desc' => 'Glute activation with mini-band.',
        'instructions' => "Stand shoulder-width.\nStep laterally for 10 reps each side.",
        'target_munscle' => 'Glutes',
        'body_area' => 'Hip',
        'difficulety_klevel' => 'Beginner',
        'equipment_needed' => 'Mini band',
        'is_active' => true,
        'is_default' => true,
    ]);

    $response = $this->actingAs($admin)
        ->get('/admin-dashboard/exercise-details?exercise_id='.$exercise->getKey());

    $response->assertOk();
    $response->assertSee('Lateral Band Walk', false);
    $response->assertSee('Glute activation with mini-band.', false);
    $response->assertSee('Step laterally for 10 reps each side.', false);
    $response->assertSee('Glutes', false);
    $response->assertSee('Hip', false);
    $response->assertSee('Beginner', false);
    $response->assertSee('Mini band', false);
    $response->assertSee('Active', false);
    $response->assertSee('Default library', false);
    $response->assertSee('Classification', false);
    $response->assertSee('Library status', false);
    $response->assertSee('Audit', false);
});

it('renders dashes and inactive/custom badges when fields are null', function (): void {
    $admin = User::factory()->admin()->create();

    $exercise = Exercise::query()->create([
        'name' => 'Bare Stance',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'is_active' => false,
        'is_default' => false,
    ]);

    $response = $this->actingAs($admin)
        ->get('/admin-dashboard/exercise-details?exercise_id='.$exercise->getKey());

    $response->assertOk();
    $response->assertSee('Bare Stance', false);
    $response->assertSee('Inactive', false);
    $response->assertSee('Custom', false);
    $response->assertSee('—', false);
});

it('renders the audit timestamps for the exercise', function (): void {
    $admin = User::factory()->admin()->create();

    $exercise = Exercise::query()->create([
        'name' => 'Probe Exercise',
        'desc' => 'short',
        'instructions' => 'do it',
        'target_munscle' => 'Quadriceps',
        'body_area' => 'Knee',
        'difficulety_klevel' => 'Intermediate',
        'equipment_needed' => 'Resistance band',
        'is_active' => true,
        'is_default' => false,
    ]);

    $response = $this->actingAs($admin)
        ->get('/admin-dashboard/exercise-details?exercise_id='.$exercise->getKey());

    $response->assertOk();
    $response->assertSee('Created', false);
    $response->assertSee('Last updated', false);
    $response->assertSee('#'.$exercise->getKey(), false);
    $response->assertSee($exercise->created_at?->format('M j, Y') ?? 'never', false);
});

it('returns 404 when the exercise id query parameter is missing', function (): void {
    $admin = User::factory()->admin()->create();

    $response = $this->actingAs($admin)
        ->get('/admin-dashboard/exercise-details');

    $response->assertNotFound();
});

it('returns 404 when the exercise does not exist', function (): void {
    $admin = User::factory()->admin()->create();

    $response = $this->actingAs($admin)
        ->get('/admin-dashboard/exercise-details?exercise_id=999999');

    $response->assertNotFound();
});

it('forbids non-admins from accessing the admin exercise details page', function (): void {
    $physio = User::factory()->therapist()->create();

    $exercise = Exercise::query()->create([
        'name' => 'Locked Out Movement',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => true,
    ]);

    $response = $this->actingAs($physio)
        ->get('/admin-dashboard/exercise-details?exercise_id='.$exercise->getKey());

    expect($response->getStatusCode())->toBeIn([302, 403, 404]);
});

it('renders the edit and disabled delete buttons on the admin details page', function (): void {
    $admin = User::factory()->admin()->create();

    $exercise = Exercise::query()->create([
        'name' => 'Buttons Probe',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => false,
    ]);

    $response = $this->actingAs($admin)
        ->get('/admin-dashboard/exercise-details?exercise_id='.$exercise->getKey());

    $response->assertOk();
    $response->assertSee('admin-exercise-details__action-btn--edit', false);
    $response->assertSee('admin-exercise-details__action-btn--delete', false);
    $response->assertSee('Delete is not enabled yet', false);
});

it('includes current custom target muscle and body area in the details edit modal options', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $exercise = Exercise::query()->create([
        'name' => 'Custom Classification Probe',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => 'Rhomboids',
        'body_area' => 'Elbow',
        'difficulety_klevel' => 'Beginner',
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => false,
    ]);

    $component = Livewire::test(ExerciseDetails::class, ['exerciseId' => (int) $exercise->getKey()]);

    $filterOptions = $component->get('adminExerciseFilterOptions');

    expect($filterOptions['target_muscles'])->toContain('Rhomboids')
        ->and($filterOptions['body_areas'])->toContain('Elbow');
});

it('updates the exercise via the admin details Livewire method and persists the change', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $exercise = Exercise::query()->create([
        'name' => 'Original Stance',
        'desc' => 'old',
        'instructions' => null,
        'target_munscle' => 'Quadriceps',
        'body_area' => 'Knee',
        'difficulety_klevel' => 'Beginner',
        'equipment_needed' => 'Band',
        'is_active' => true,
        'is_default' => true,
    ]);

    Livewire::test(ExerciseDetails::class, ['exerciseId' => (int) $exercise->getKey()])
        ->call('updateExercise', (int) $exercise->getKey(), [
            'name' => 'Renamed Stance',
            'desc' => 'new desc',
            'instructions' => 'Brace core.',
            'target_munscle' => 'Glutes',
            'body_area' => 'Hip',
            'difficulety_klevel' => 'Advanced',
            'equipment_needed' => 'Resistance band',
            'is_active' => false,
            'is_default' => false,
        ]);

    $exercise->refresh();

    expect($exercise->name)->toBe('Renamed Stance')
        ->and($exercise->desc)->toBe('new desc')
        ->and($exercise->instructions)->toBe('Brace core.')
        ->and($exercise->target_munscle)->toBe('Glutes')
        ->and($exercise->body_area)->toBe('Hip')
        ->and($exercise->difficulety_klevel)->toBe('Advanced')
        ->and($exercise->equipment_needed)->toBe('Resistance band')
        ->and((bool) $exercise->is_active)->toBeFalse()
        ->and((bool) $exercise->is_default)->toBeFalse();
});

it('does not update when admin details validation fails on the edit form', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $exercise = Exercise::query()->create([
        'name' => 'Stays The Same',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => true,
    ]);

    Livewire::test(ExerciseDetails::class, ['exerciseId' => (int) $exercise->getKey()])
        ->call('updateExercise', (int) $exercise->getKey(), [
            'name' => '',
            'desc' => null,
            'instructions' => null,
            'target_munscle' => null,
            'body_area' => null,
            'difficulety_klevel' => null,
            'equipment_needed' => null,
            'is_active' => true,
            'is_default' => true,
        ]);

    $exercise->refresh();

    expect($exercise->name)->toBe('Stays The Same');
});

it('maps Not specified to null when updating from the details page', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $exercise = Exercise::query()->create([
        'name' => 'Reset Probe',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => 'Quadriceps',
        'body_area' => 'Knee',
        'difficulety_klevel' => 'Beginner',
        'equipment_needed' => 'Band',
        'is_active' => true,
        'is_default' => true,
    ]);

    Livewire::test(ExerciseDetails::class, ['exerciseId' => (int) $exercise->getKey()])
        ->call('updateExercise', (int) $exercise->getKey(), [
            'name' => 'Reset Probe',
            'desc' => null,
            'instructions' => null,
            'target_munscle' => 'Not specified',
            'body_area' => 'Not specified',
            'difficulety_klevel' => 'Not specified',
            'equipment_needed' => '',
            'is_active' => true,
            'is_default' => true,
        ]);

    $exercise->refresh();

    expect($exercise->target_munscle)->toBeNull()
        ->and($exercise->body_area)->toBeNull()
        ->and($exercise->difficulety_klevel)->toBeNull()
        ->and($exercise->equipment_needed)->toBeNull();
});
