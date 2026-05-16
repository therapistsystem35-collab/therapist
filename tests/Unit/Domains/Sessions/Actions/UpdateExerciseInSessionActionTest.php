<?php

declare(strict_types=1);

use App\Domains\Exercises\Models\Exercise;
use App\Domains\Sessions\Actions\UpdateExerciseInSessionAction;
use App\Domains\Sessions\DTO\AddExerciseToSessionData;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Models\WorkoutSession;

it('updates session exercise fields including eequipment', function () {
    $session = WorkoutSession::factory()->create();
    $exercise = Exercise::query()->create([
        'name' => 'Lunge',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => true,
    ]);
    $row = SessionExercise::query()->create([
        'session_id' => $session->id,
        'exercise_id' => $exercise->id,
        'sets' => 1,
        'reps' => 5,
        'weight' => null,
        'duration_seconds' => null,
        'eequipment' => 'Old equipment',
        'notes' => null,
    ]);

    $data = new AddExerciseToSessionData(
        sessionId: (int) $session->id,
        exerciseId: (int) $exercise->id,
        sets: 4,
        reps: 12,
        weight: 20.0,
        durationSeconds: 90,
        equipment: 'Dumbbells',
        notes: 'Updated row',
    );

    $updated = app(UpdateExerciseInSessionAction::class)->execute($row, $data);

    expect($updated->eequipment)->toBe('Dumbbells')
        ->and($updated->sets)->toBe(4)
        ->and($updated->notes)->toBe('Updated row');
});

it('returns the updated SessionExercise model', function () {
    $session = WorkoutSession::factory()->create();
    $exercise = Exercise::query()->create([
        'name' => 'Plank',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => true,
    ]);
    $row = SessionExercise::query()->create([
        'session_id' => $session->id,
        'exercise_id' => $exercise->id,
        'sets' => null,
        'reps' => null,
        'weight' => null,
        'duration_seconds' => null,
        'eequipment' => null,
        'notes' => null,
    ]);

    $data = new AddExerciseToSessionData(
        sessionId: (int) $session->id,
        exerciseId: (int) $exercise->id,
        sets: 1,
        reps: 1,
        weight: null,
        durationSeconds: 30,
        equipment: null,
        notes: null,
    );

    expect(app(UpdateExerciseInSessionAction::class)->execute($row, $data))
        ->toBeInstanceOf(SessionExercise::class);
});
