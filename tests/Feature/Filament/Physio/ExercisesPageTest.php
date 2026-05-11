<?php

declare(strict_types=1);

use App\Domains\Exercises\Models\Exercise;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\ExerciseDetails;
use App\Filament\Physio\Pages\Exercises;
use Livewire\Livewire;

it('allows physio therapists to create an exercise', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    Livewire::test(Exercises::class)
        ->call('createExercise', [
            'name' => 'Band Pull Apart',
            'desc' => 'Postural correction drill.',
            'body_area' => 'Shoulder',
            'difficulety_klevel' => 'Beginner',
            'instructions' => 'Control tempo.',
            'target_munscle' => 'Rhomboids',
            'equipment_needed' => 'Resistance band',
        ]);

    $row = Exercise::query()->where('name', 'Band Pull Apart')->first();

    expect($row)->not->toBeNull()
        ->and($row->body_area)->toBe('Shoulder')
        ->and($row->target_munscle)->toBe('Rhomboids')
        ->and($row->equipment_needed)->toBe('Resistance band')
        ->and($row->desc)->toBe('Postural correction drill.')
        ->and($row->instructions)->toBe('Control tempo.');
});

it('stores null metadata when selects are not specified', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    Livewire::test(Exercises::class)
        ->call('createExercise', [
            'name' => 'Unspecified meta',
            'desc' => null,
            'body_area' => 'Not specified',
            'difficulety_klevel' => 'Not specified',
            'instructions' => null,
            'target_munscle' => null,
            'equipment_needed' => null,
        ]);

    $row = Exercise::query()->where('name', 'Unspecified meta')->first();

    expect($row)->not->toBeNull()
        ->and($row->body_area)->toBeNull()
        ->and($row->difficulety_klevel)->toBeNull()
        ->and($row->desc)->toBeNull()
        ->and($row->instructions)->toBeNull();
});

it('does not create an exercise when validation fails', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    Livewire::test(Exercises::class)
        ->call('createExercise', [
            'name' => '',
            'desc' => 'Missing name',
            'body_area' => 'Shoulder',
            'difficulety_klevel' => 'Beginner',
        ]);

    expect(Exercise::query()->where('desc', 'Missing name')->exists())->toBeFalse();
});

it('does not create an exercise when name exceeds column length', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    Livewire::test(Exercises::class)
        ->call('createExercise', [
            'name' => str_repeat('a', 256),
            'desc' => 'x',
            'body_area' => 'Shoulder',
            'difficulety_klevel' => 'Beginner',
            'instructions' => null,
            'target_munscle' => null,
            'equipment_needed' => null,
        ]);

    expect(Exercise::query()->where('desc', 'x')->exists())->toBeFalse();
});

it('allows physio therapists to open exercise details for a valid exercise', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $exercise = Exercise::query()->create([
        'name' => 'Detail View Target',
        'desc' => 'd',
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => 'Knee',
        'difficulety_klevel' => 'Beginner',
        'equipment_needed' => null,
    ]);

    $url = ExerciseDetails::getUrl(['exercise' => (int) $exercise->getKey()], panel: 'physio');

    $this->actingAs($user)->get($url)->assertOk()->assertSee('Detail View Target', false)->assertSee('Summary', false)->assertSee('Description', false);
});

it('returns 404 from exercise details when exercise does not exist', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $url = ExerciseDetails::getUrl(['exercise' => 999_999_999], panel: 'physio');

    $this->actingAs($user)->get($url)->assertNotFound();
});

it('forbids admins from opening physio exercise details', function (): void {
    $admin = User::factory()->admin()->create();

    $exercise = Exercise::query()->create([
        'name' => 'Admin blocked',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
    ]);

    $url = ExerciseDetails::getUrl(['exercise' => (int) $exercise->getKey()], panel: 'physio');

    $this->actingAs($admin)->get($url)->assertForbidden();
});

it('forbids non-physio panel users from opening the Exercises page', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(Exercises::class)->assertForbidden();
});

it('returns persisted exercises as JSON for physio therapists', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    Exercise::query()->create([
        'name' => 'From Database Row',
        'desc' => 'Stored description',
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => 'Back',
        'difficulety_klevel' => 'Advanced',
        'equipment_needed' => null,
    ]);

    $response = $this->actingAs($user)->getJson(route('physio.api.exercises'));

    $response->assertOk();
    $response->assertJsonFragment([
        'name' => 'From Database Row',
        'body_area' => 'Back',
        'difficulety_klevel' => 'Advanced',
    ]);
});

it('forbids the physio exercises JSON endpoint for admins', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->getJson(route('physio.api.exercises'))->assertForbidden();
});

it('allows physio therapists to update an exercise', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $row = Exercise::query()->create([
        'name' => 'Old Name',
        'desc' => 'Old description',
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => 'Shoulder',
        'difficulety_klevel' => 'Beginner',
        'equipment_needed' => null,
    ]);

    $this->actingAs($user);

    Livewire::test(Exercises::class)
        ->call('updateExercise', (int) $row->getKey(), [
            'name' => 'Updated Name',
            'desc' => 'Updated description',
            'body_area' => 'Core',
            'difficulety_klevel' => 'Advanced',
            'instructions' => 'Go slow.',
            'target_munscle' => 'Abs',
            'equipment_needed' => 'Mat',
        ]);

    $row->refresh();

    expect($row->name)->toBe('Updated Name')
        ->and($row->desc)->toBe('Updated description')
        ->and($row->body_area)->toBe('Core')
        ->and($row->difficulety_klevel)->toBe('Advanced')
        ->and($row->target_munscle)->toBe('Abs')
        ->and($row->equipment_needed)->toBe('Mat')
        ->and($row->instructions)->toBe('Go slow.');
});
