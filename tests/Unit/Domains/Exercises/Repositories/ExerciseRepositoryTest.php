<?php

declare(strict_types=1);

use App\Domains\Exercises\Interface\Repositories\IExerciseRepository;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Models\TherapistProfile;

it('lists default active exercises and therapist-owned exercises for a physio', function () {
    $therapist = makeTherapistProfile();
    $other = makeTherapistProfile();

    Exercise::query()->create([
        'name' => 'Default active',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => true,
    ]);

    Exercise::query()->create([
        'name' => 'Therapist custom',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'user_id' => $therapist->user_id,
        'is_active' => true,
        'is_default' => false,
    ]);

    Exercise::query()->create([
        'name' => 'Other therapist custom',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'user_id' => $other->user_id,
        'is_active' => true,
        'is_default' => false,
    ]);

    $results = app(IExerciseRepository::class)
        ->listForPhysioTherapistOrderedByName((int) $therapist->user_id);

    expect($results->pluck('name'))->toContain('Default active', 'Therapist custom')
        ->and($results->pluck('name'))->not->toContain('Other therapist custom');
});

it('reports when an exercise is referenced by session_exercise', function () {
    $exercise = Exercise::query()->create([
        'name' => 'Referenced',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => true,
    ]);
    $session = WorkoutSession::factory()->create();

    SessionExercise::query()->create([
        'session_id' => $session->id,
        'exercise_id' => $exercise->id,
        'sets' => null,
        'reps' => null,
        'weight' => null,
        'duration_seconds' => null,
        'eequipment' => null,
        'notes' => null,
    ]);

    expect(app(IExerciseRepository::class)->isReferencedBySessionExercise((int) $exercise->id))->toBeTrue();
});

it('returns false when exercise is not referenced by session_exercise', function () {
    $exercise = Exercise::query()->create([
        'name' => 'Unreferenced',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => true,
    ]);

    expect(app(IExerciseRepository::class)->isReferencedBySessionExercise((int) $exercise->id))->toBeFalse();
});

it('finds an exercise by id', function () {
    $exercise = Exercise::query()->create([
        'name' => 'Find me',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => true,
    ]);

    $found = app(IExerciseRepository::class)->findById((int) $exercise->id);

    expect($found)->not->toBeNull()
        ->and($found->name)->toBe('Find me');
});
