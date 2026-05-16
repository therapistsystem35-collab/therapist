<?php

declare(strict_types=1);

use App\Domains\Exercises\Models\Exercise;
use App\Domains\Sessions\Interface\Repositories\ISessionExerciseRepository;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Models\WorkoutSession;

it('does not list session exercises belonging to another session', function () {
    $session1 = WorkoutSession::factory()->create();
    $session2 = WorkoutSession::factory()->create();
    $exercise = Exercise::query()->create([
        'name' => 'Row',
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
        'session_id' => $session1->id,
        'exercise_id' => $exercise->id,
        'sets' => null,
        'reps' => null,
        'weight' => null,
        'duration_seconds' => null,
        'eequipment' => null,
        'notes' => null,
    ]);

    $results = app(ISessionExerciseRepository::class)->listForSession((int) $session2->id);

    expect($results->pluck('id'))->not->toContain($row->id);
});

it('returns session exercises for the correct session', function () {
    $session = WorkoutSession::factory()->create();
    $exercise = Exercise::query()->create([
        'name' => 'Curl',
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
        'sets' => 3,
        'reps' => 10,
        'weight' => null,
        'duration_seconds' => null,
        'eequipment' => 'Band',
        'notes' => null,
    ]);

    $results = app(ISessionExerciseRepository::class)->listForSession((int) $session->id);

    expect($results->pluck('id'))->toContain($row->id)
        ->and($results->first()->eequipment)->toBe('Band');
});

it('returns null when session exercise id does not exist', function () {
    expect(app(ISessionExerciseRepository::class)->findById(999999))->toBeNull();
});
