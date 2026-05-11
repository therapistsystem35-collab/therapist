<?php

declare(strict_types=1);

use App\Domains\Exercises\Models\Exercise;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\Exercises;
use Livewire\Livewire;

it('allows physio therapists to create an exercise', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    Livewire::test(Exercises::class)
        ->call('createExercise', [
            'name' => 'Band Pull Apart',
            'description' => 'Postural correction drill.',
            'bodyPart' => 'Shoulder',
            'difficulty' => 'Beginner',
            'type' => 'Mobility',
            'duration' => '5 min',
            'reps' => '12',
            'sets' => '2',
            'instructions' => 'Control tempo.',
            'videoUrl' => null,
            'targetMuscle' => 'Rhomboids',
            'equipmentNeeded' => 'Resistance band',
        ]);

    $row = Exercise::query()->where('name', 'Band Pull Apart')->first();

    expect($row)->not->toBeNull()
        ->and($row->body_area)->toBe('Shoulder')
        ->and($row->target_munscle)->toBe('Rhomboids')
        ->and($row->equipment_needed)->toBe('Resistance band')
        ->and($row->desc)->toBe('Postural correction drill.');
});

it('does not create an exercise when validation fails', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    Livewire::test(Exercises::class)
        ->call('createExercise', [
            'name' => '',
            'description' => 'Missing name',
            'bodyPart' => 'Shoulder',
            'difficulty' => 'Beginner',
            'type' => 'Mobility',
        ]);

    expect(Exercise::query()->where('desc', 'Missing name')->exists())->toBeFalse();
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
    $response->assertJsonFragment(['name' => 'From Database Row', 'bodyPart' => 'Back', 'difficulty' => 'Advanced']);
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
            'description' => 'Updated description',
            'bodyPart' => 'Core',
            'difficulty' => 'Advanced',
            'type' => 'Strength',
            'duration' => '5 min',
            'reps' => '10',
            'sets' => '2',
            'instructions' => 'Go slow.',
            'videoUrl' => null,
            'targetMuscle' => 'Abs',
            'equipmentNeeded' => 'Mat',
        ]);

    $row->refresh();

    expect($row->name)->toBe('Updated Name')
        ->and($row->desc)->toBe('Updated description')
        ->and($row->body_area)->toBe('Core')
        ->and($row->difficulety_klevel)->toBe('Advanced')
        ->and($row->target_munscle)->toBe('Abs')
        ->and($row->equipment_needed)->toBe('Mat');
});
