<?php

declare(strict_types=1);

use App\Domains\Exercises\Actions\CreateExerciseAction;
use App\Domains\Exercises\DTO\CreateExerciseData;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\System_Loggings\Models\AuditLog;

it('creates an exercise with target_munscle and difficulety_klevel columns', function () {
    $data = new CreateExerciseData(
        name: 'hamstring stretch',
        desc: 'Stretch',
        instructions: 'Hold 30s',
        targetMuscle: 'hamstrings',
        bodyArea: 'Legs',
        difficultyLevel: 'easy',
        equipmentNeeded: 'Mat',
    );

    $exercise = app(CreateExerciseAction::class)->execute($data);

    expect($exercise)->toBeInstanceOf(Exercise::class)
        ->and($exercise->name)->toBe('Hamstring Stretch')
        ->and($exercise->target_munscle)->toBe('hamstrings')
        ->and($exercise->difficulety_klevel)->toBe('easy');
});

it('persists the exercise in the database', function () {
    $data = new CreateExerciseData(name: 'Bridge', desc: null, instructions: null, targetMuscle: null, bodyArea: null, difficultyLevel: null, equipmentNeeded: null);

    $exercise = app(CreateExerciseAction::class)->execute($data);

    expect(\Illuminate\Support\Facades\DB::table('exercise')->where('id', $exercise->id)->exists())->toBeTrue();
});

it('writes exercise.created audit after creation', function () {
    $data = new CreateExerciseData(name: 'Audit test', desc: null, instructions: null, targetMuscle: null, bodyArea: null, difficultyLevel: null, equipmentNeeded: null);

    $exercise = app(CreateExerciseAction::class)->execute($data);

    expect(AuditLog::query()->where('action', 'exercise.created')->where('entity_id', $exercise->id)->exists())->toBeTrue();
});

it('returns an Exercise model instance', function () {
    $data = new CreateExerciseData(name: 'Return type', desc: null, instructions: null, targetMuscle: null, bodyArea: null, difficultyLevel: null, equipmentNeeded: null);

    expect(app(CreateExerciseAction::class)->execute($data))->toBeInstanceOf(Exercise::class);
});
