<?php

declare(strict_types=1);

use App\Domains\Exercises\Actions\DeleteExerciseAction;
use App\Domains\Exercises\DTO\DeleteExerciseData;
use App\Domains\Exercises\Exceptions\ExerciseCannotBeDeleted;
use App\Domains\Exercises\Interface\Repositories\IExerciseRepository;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\System_Loggings\Models\AuditLog;
use Illuminate\Database\Eloquent\ModelNotFoundException;

it('deletes an exercise when it is not referenced by session_exercise', function (): void {
    $exercise = Exercise::query()->create([
        'name' => 'Deletable Row',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => true,
    ]);

    $repository = Mockery::mock(IExerciseRepository::class);
    $repository->shouldReceive('findById')
        ->once()
        ->with((int) $exercise->getKey())
        ->andReturn($exercise);
    $repository->shouldReceive('isReferencedBySessionExercise')
        ->once()
        ->with((int) $exercise->getKey())
        ->andReturn(false);
    $repository->shouldReceive('delete')
        ->once()
        ->with($exercise)
        ->andReturnUsing(function (Exercise $model): void {
            $model->delete();
        });

    app()->instance(IExerciseRepository::class, $repository);

    app(DeleteExerciseAction::class)->execute(new DeleteExerciseData(id: (int) $exercise->getKey()));

    expect(Exercise::query()->find($exercise->getKey()))->toBeNull()
        ->and(AuditLog::query()->where('action', 'exercise.deleted')->where('entity_id', $exercise->getKey())->exists())->toBeTrue();
});

it('throws when exercise is referenced by session_exercise', function (): void {
    $exercise = Exercise::query()->create([
        'name' => 'Locked Row',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => true,
    ]);

    $repository = Mockery::mock(IExerciseRepository::class);
    $repository->shouldReceive('findById')
        ->once()
        ->andReturn($exercise);
    $repository->shouldReceive('isReferencedBySessionExercise')
        ->once()
        ->andReturn(true);
    $repository->shouldNotReceive('delete');

    app()->instance(IExerciseRepository::class, $repository);

    expect(fn () => app(DeleteExerciseAction::class)->execute(new DeleteExerciseData(id: (int) $exercise->getKey())))
        ->toThrow(ExerciseCannotBeDeleted::class);
});

it('throws when exercise is not found', function (): void {
    $repository = Mockery::mock(IExerciseRepository::class);
    $repository->shouldReceive('findById')->once()->andReturn(null);

    app()->instance(IExerciseRepository::class, $repository);

    expect(fn () => app(DeleteExerciseAction::class)->execute(new DeleteExerciseData(id: 999999)))
        ->toThrow(ModelNotFoundException::class);
});
