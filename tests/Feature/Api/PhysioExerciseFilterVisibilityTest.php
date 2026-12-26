<?php

declare(strict_types=1);

use App\Domains\Exercises\Models\Exercise;
use App\Domains\Users\Models\User;

function filterExercise(array $attributes): Exercise
{
    return Exercise::query()->create([
        'desc' => 'Test',
        'instructions' => 'Test',
        'target_munscle' => 'quadriceps',
        'body_area' => 'knee',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => 'band',
        ...$attributes,
    ]);
}

it('previews then applies visibility to every exercise matching the filter', function (): void {
    $owner = User::query()->findOrFail(makeTherapistProfile()->user_id);
    $match = filterExercise(['user_id' => $owner->id, 'name' => 'Filter match', 'is_default' => false, 'is_active' => true]);
    $miss = filterExercise(['user_id' => $owner->id, 'name' => 'Unrelated', 'is_default' => false, 'is_active' => true]);
    $body = ['q' => 'Filter match', 'library_source' => 'mine', 'active_status' => 'all', 'is_active' => false];

    $this->postJson('/api/physio/exercises/active/filter', $body)->assertUnauthorized();

    $this->actingAs($owner)->postJson('/api/physio/exercises/active/filter', ['q' => 'x'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['is_active']);

    $this->postJson('/api/physio/exercises/active/preview', $body)
        ->assertOk()
        ->assertJsonStructure(['data' => ['default_count', 'custom_count', 'total', 'library_mode_changed']])
        ->assertJsonPath('data.custom_count', 1);
    expect($match->fresh()->is_active)->toBeTrue();

    $this->postJson('/api/physio/exercises/active/filter', $body)->assertOk();

    expect($match->fresh()->is_active)->toBeFalse()
        ->and($miss->fresh()->is_active)->toBeTrue();
});

it('never changes another therapist\'s exercises', function (): void {
    $owner = User::query()->findOrFail(makeTherapistProfile()->user_id);
    $other = User::query()->findOrFail(makeTherapistProfile()->user_id);
    $theirs = filterExercise(['user_id' => $other->id, 'name' => 'Filter match', 'is_default' => false, 'is_active' => true]);

    $this->actingAs($owner)->postJson('/api/physio/exercises/active/filter', ['q' => 'Filter match', 'library_source' => 'all', 'active_status' => 'all', 'is_active' => false])->assertOk();

    expect($theirs->fresh()->is_active)->toBeTrue();
});
