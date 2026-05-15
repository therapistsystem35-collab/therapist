<?php

declare(strict_types=1);

use App\Domains\Exercises\Support\ExerciseTargetMuscles;

uses(Tests\TestCase::class);

it('loads exercise target muscles from json data file', function (): void {
    $values = ExerciseTargetMuscles::values();

    expect($values)->toContain('rhomboids', 'gluteus_maximus', 'rectus_abdominis')
        ->and(ExerciseTargetMuscles::label('latissimus_dorsi'))->toBe('Latissimus Dorsi')
        ->and(ExerciseTargetMuscles::physioValidationValues())->toContain('Not specified');
});
