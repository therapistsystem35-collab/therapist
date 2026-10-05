<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Domains\Exercises\Actions\UpdateExerciseAction;
use App\Domains\Exercises\DTO\UpdateExerciseData;
use App\Domains\Exercises\Models\Exercise;
use Illuminate\Database\Eloquent\ModelNotFoundException;

it('updates exercise fields using typo column names', function () {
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

it('writes exercise.updated audit after a successful update', function () {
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

    $updated = app(UpdateExerciseAction::class)->execute($data);

    expect(AuditLog::query()->where('action', 'exercise.updated')->where('entity_id', $updated->id)->exists())->toBeTrue();
});

it('throws when the exercise does not exist', function () {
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


function storedExerciseForPartialUpdate(): Exercise
{
    return Exercise::query()->create([
        'name' => 'Stored Name',
        'desc' => 'Stored desc',
        'instructions' => 'Stored instructions',
        'video_url' => 'https://example.com/stored',
        'target_munscle' => 'gluteus_maximus',
        'body_area' => 'hip',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => 'Stored equipment',
        'is_active' => true,
        'is_default' => false,
    ]);
}

function partialUpdate(Exercise $exercise, array $provided, array $values = []): Exercise
{
    return app(UpdateExerciseAction::class)->execute(new UpdateExerciseData(
        id: (int) $exercise->id,
        name: $values['name'] ?? 'Ignored',
        desc: $values['desc'] ?? null,
        instructions: $values['instructions'] ?? null,
        targetMuscle: $values['targetMuscle'] ?? null,
        bodyArea: $values['bodyArea'] ?? null,
        difficultyLevel: $values['difficultyLevel'] ?? null,
        equipmentNeeded: $values['equipmentNeeded'] ?? null,
        userId: null,
        isActive: $values['isActive'] ?? false,
        isDefault: false,
        videoUrl: $values['videoUrl'] ?? null,
        provided: $provided,
    ));
}

it('leaves every omitted field intact when only one column is provided', function (string $column, array $values, string $expectedAttribute, mixed $expected): void {
    $exercise = storedExerciseForPartialUpdate();
    $before = $exercise->only(UpdateExerciseData::PARTIAL_COLUMNS);

    $updated = partialUpdate($exercise, [$column], $values);

    $after = $updated->only(UpdateExerciseData::PARTIAL_COLUMNS);
    unset($before[$column], $after[$column]);

    expect($after)->toBe($before)
        ->and($updated->getAttribute($expectedAttribute))->toBe($expected);
})->with([
    'name' => ['name', ['name' => 'new name'], 'name', 'New Name'],
    'desc' => ['desc', ['desc' => 'New desc'], 'desc', 'New desc'],
    'instructions' => ['instructions', ['instructions' => 'New steps'], 'instructions', 'New steps'],
    'video_url' => ['video_url', ['videoUrl' => 'https://example.com/new'], 'video_url', 'https://example.com/new'],
    'target_munscle' => ['target_munscle', ['targetMuscle' => 'quadriceps'], 'target_munscle', 'quadriceps'],
    'body_area' => ['body_area', ['bodyArea' => 'knee'], 'body_area', 'knee'],
    'difficulety_klevel' => ['difficulety_klevel', ['difficultyLevel' => 'advanced'], 'difficulety_klevel', 'advanced'],
    'equipment_needed' => ['equipment_needed', ['equipmentNeeded' => 'Band'], 'equipment_needed', 'Band'],
    'is_active' => ['is_active', ['isActive' => false], 'is_active', false],
]);

it('clears a provided field that is null', function (string $column): void {
    $exercise = storedExerciseForPartialUpdate();

    $updated = partialUpdate($exercise, [$column]);

    expect($updated->getAttribute($column))->toBeNull();
})->with(['desc', 'instructions', 'video_url', 'target_munscle', 'body_area', 'difficulety_klevel', 'equipment_needed']);

it('does not validate or require a name when the name is omitted', function (): void {
    $exercise = storedExerciseForPartialUpdate();

    $updated = partialUpdate($exercise, ['desc'], ['name' => '', 'desc' => 'Only desc']);

    expect($updated->name)->toBe('Stored Name')
        ->and($updated->desc)->toBe('Only desc');
});

it('still rejects an invalid video url that is provided', function (): void {
    $exercise = storedExerciseForPartialUpdate();

    expect(fn () => partialUpdate($exercise, ['video_url'], ['videoUrl' => 'not a url']))
        ->toThrow(\App\Domains\Exercises\Exceptions\InvalidExerciseDataException::class);

    expect($exercise->fresh()->video_url)->toBe('https://example.com/stored');
});

it('accepts an unchanged off-catalog target muscle and difficulty but rejects a new one', function (): void {
    $exercise = Exercise::query()->create([
        'name' => 'Legacy Values',
        'target_munscle' => 'shoulders',
        'difficulety_klevel' => 'novice',
        'is_active' => true,
        'is_default' => false,
    ]);

    $updated = partialUpdate($exercise, ['target_munscle', 'difficulety_klevel'], [
        'targetMuscle' => 'shoulders',
        'difficultyLevel' => 'novice',
    ]);

    expect($updated->target_munscle)->toBe('shoulders')
        ->and($updated->difficulety_klevel)->toBe('novice');

    expect(fn () => partialUpdate($exercise, ['target_munscle'], ['targetMuscle' => 'delts-ish']))
        ->toThrow(\App\Domains\Exercises\Exceptions\InvalidExerciseDataException::class);
});
