<?php

declare(strict_types=1);

use App\Domains\Exercises\Models\Exercise;
use App\Domains\Sessions\Actions\AddExerciseToSessionAction;
use App\Domains\Sessions\DTO\AddExerciseToSessionData;
use App\Domains\Sessions\Exceptions\InvalidSessionExerciseException;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Models\WorkoutSession;
use Illuminate\Support\Facades\DB;

function makeExerciseRow(): Exercise
{
    return Exercise::query()->create([
        'name' => 'Squat',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => 'Quadriceps',
        'body_area' => 'Legs',
        'difficulety_klevel' => 'Beginner',
        'equipment_needed' => 'Barbell',
        'is_active' => true,
        'is_default' => true,
    ]);
}

it('adds an exercise to a session using the eequipment column', function () {
    $session = WorkoutSession::factory()->create();
    $exercise = makeExerciseRow();

    $data = new AddExerciseToSessionData(
        sessionId: (int) $session->id,
        exerciseId: (int) $exercise->id,
        sets: 3,
        reps: 10,
        weight: 50.5,
        durationSeconds: null,
        equipment: 'Resistance band',
        notes: 'Controlled tempo',
    );

    $row = app(AddExerciseToSessionAction::class)->execute($data);

    expect($row)->toBeInstanceOf(SessionExercise::class)
        ->and($row->eequipment)->toBe('Resistance band')
        ->and($row->sets)->toBe(3);
});

it('persists the session exercise pivot row', function () {
    $session = WorkoutSession::factory()->create();
    $exercise = makeExerciseRow();

    $data = new AddExerciseToSessionData(
        sessionId: (int) $session->id,
        exerciseId: (int) $exercise->id,
        sets: 2,
        reps: 8,
        weight: null,
        durationSeconds: 60,
        equipment: null,
        notes: null,
    );

    $row = app(AddExerciseToSessionAction::class)->execute($data);

    expect(DB::table('session_exercise')->where('id', $row->id)->exists())->toBeTrue();
});

it('returns a SessionExercise model instance', function () {
    $session = WorkoutSession::factory()->create();
    $exercise = makeExerciseRow();

    $data = new AddExerciseToSessionData(
        sessionId: (int) $session->id,
        exerciseId: (int) $exercise->id,
        sets: 1,
        reps: null,
        weight: null,
        durationSeconds: null,
        equipment: null,
        notes: null,
    );

    expect(app(AddExerciseToSessionAction::class)->execute($data))->toBeInstanceOf(SessionExercise::class);
});

it('rejects rows with no sets, reps, or duration', function () {
    $session = WorkoutSession::factory()->create();
    $exercise = makeExerciseRow();

    $data = new AddExerciseToSessionData(
        sessionId: (int) $session->id,
        exerciseId: (int) $exercise->id,
        sets: null,
        reps: null,
        weight: null,
        durationSeconds: null,
        equipment: null,
        notes: null,
    );

    expect(fn () => app(AddExerciseToSessionAction::class)->execute($data))
        ->toThrow(InvalidSessionExerciseException::class);
});
