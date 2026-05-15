<?php

declare(strict_types=1);

use App\Domains\Exercises\Support\ExerciseBodyAreas;

uses(Tests\TestCase::class);

it('loads exercise body areas from json data file', function (): void {
    $values = ExerciseBodyAreas::values();

    expect($values)->toContain('neck', 'shoulder', 'jaw_tmj')
        ->and(ExerciseBodyAreas::label('upper_back'))->toBe('Upper Back')
        ->and(ExerciseBodyAreas::label('jaw_tmj'))->toBe('Jaw / TMJ')
        ->and(ExerciseBodyAreas::physioValidationValues())->toContain('Not specified');
});
