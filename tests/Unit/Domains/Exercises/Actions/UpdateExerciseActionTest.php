<?php

declare(strict_types=1);

use App\Domains\Exercises\Actions\UpdateExerciseAction;
use App\Domains\Exercises\DTO\UpdateExerciseData;
use App\Domains\Exercises\Events\ExerciseUpdated;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\System_Loggings\Models\AuditLog;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Event;

it('updates exercise fields using typo column names', function () {
    Event::fake([ExerciseUpdated::class]);

    $exercise = Exercise::query()->create([
        'name' => 'Old',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => 'Old muscle',
        'body_area' => null,
        'difficulety_klevel' => 'Easy',
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => true,
    ]);

    $data = new UpdateExerciseData(
        id: (int) $exercise->id,
        name: 'updated stance',
        desc: 'New desc',
        instructions: null,
        targetMuscle: 'gluteus_maximus',
        bodyArea: 'Hips',
        difficultyLevel: 'advanced',
        equipmentNeeded: 'Band',
        userId: null,
        isActive: false,
        isDefault: true,
    );

    $updated = app(UpdateExerciseAction::class)->execute($data);

    expect($updated->name)->toBe('Updated Stance')
        ->and($updated->target_munscle)->toBe('gluteus_maximus')
        ->and($updated->difficulety_klevel)->toBe('advanced')
        ->and($updated->is_active)->toBeFalse()
        ->and(AuditLog::query()->where('action', 'exercise.updated')->where('entity_id', $updated->id)->exists())->toBeTrue();
});

it('dispatches ExerciseUpdated after a successful update', function () {
    Event::fake([ExerciseUpdated::class]);

    $exercise = Exercise::query()->create([
        'name' => 'Event',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => true,
    ]);

    $data = new UpdateExerciseData(
        id: (int) $exercise->id,
        name: 'Event updated',
        desc: null,
        instructions: null,
        targetMuscle: null,
        bodyArea: null,
        difficultyLevel: null,
        equipmentNeeded: null,
        userId: null,
        isActive: true,
        isDefault: true,
    );

    app(UpdateExerciseAction::class)->execute($data);

    Event::assertDispatched(ExerciseUpdated::class);
});

it('throws when the exercise does not exist', function () {
    Event::fake([ExerciseUpdated::class]);

    $data = new UpdateExerciseData(
        id: 999999,
        name: 'Missing',
        desc: null,
        instructions: null,
        targetMuscle: null,
        bodyArea: null,
        difficultyLevel: null,
        equipmentNeeded: null,
        userId: null,
        isActive: true,
        isDefault: false,
    );

    expect(fn () => app(UpdateExerciseAction::class)->execute($data))
        ->toThrow(ModelNotFoundException::class);
});
