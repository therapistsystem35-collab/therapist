<?php

declare(strict_types=1);

use App\Domains\Exercises\Support\ExerciseImportDifficultyResolver;

it('resolves expert difficulty from advanced movement names', function (): void {
    expect(ExerciseImportDifficultyResolver::resolve('Pistol squat'))->toBe('expert')
        ->and(ExerciseImportDifficultyResolver::resolve('Muscle up'))->toBe('expert');
});

it('resolves advanced difficulty from weighted or explosive cues', function (): void {
    expect(ExerciseImportDifficultyResolver::resolve('Weighted dip'))->toBe('advanced')
        ->and(ExerciseImportDifficultyResolver::resolve('Explosive push-up'))->toBe('advanced');
});

it('resolves beginner difficulty from assisted or stretch cues', function (): void {
    expect(ExerciseImportDifficultyResolver::resolve('Assisted pull-up', 'assisted'))->toBe('beginner')
        ->and(ExerciseImportDifficultyResolver::resolve('Hamstring stretch'))->toBe('beginner');
});

it('resolves easy difficulty from explicit easy cues', function (): void {
    expect(ExerciseImportDifficultyResolver::resolve('Easy crunch variation'))->toBe('easy');
});

it('defaults to intermediate when no keyword matches', function (): void {
    expect(ExerciseImportDifficultyResolver::resolve('Barbell back squat', 'barbell'))->toBe('intermediate')
        ->and(ExerciseImportDifficultyResolver::resolve('Push-up', 'body weight'))->toBe('intermediate');
});
