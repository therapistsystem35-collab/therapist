<?php

declare(strict_types=1);

use App\Domains\Exercises\Models\Exercise;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Sessions\Services\SessionExerciseService;
use Illuminate\Support\Facades\DB;

it('removes the session exercise row from the database', function () {
    $session = WorkoutSession::factory()->create();
    $exercise = Exercise::query()->create([
        'name' => 'Remove me',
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

    app(SessionExerciseService::class)->remove($row);

    expect(DB::table('session_exercise')->where('id', $row->id)->exists())->toBeFalse();
});
