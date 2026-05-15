<?php

declare(strict_types=1);

use App\Domains\Exercises\Support\ExerciseDifficultyLevels;

uses(Tests\TestCase::class);

it('loads exercise difficulty levels from json data file', function (): void {
    $values = ExerciseDifficultyLevels::values();

    expect($values)->toContain('beginner', 'intermediate', 'expert')
        ->and(ExerciseDifficultyLevels::label('intermediate'))->toBe('Intermediate')
        ->and(ExerciseDifficultyLevels::physioValidationValues())->toContain('Not specified');
});
