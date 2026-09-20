<?php

declare(strict_types=1);

use App\Domains\Exercises\Support\ExerciseBodyAreas;
use App\Domains\Exercises\Support\ExerciseTargetMuscles;

it('includes excel body part vocabulary in the catalog', function (): void {
    expect(ExerciseBodyAreas::values())->toContain('waist', 'upper legs', 'cardio', 'shoulders');
});

it('includes excel target muscle vocabulary in the catalog', function (): void {
    expect(ExerciseTargetMuscles::values())->toContain('abs', 'pectorals', 'upper back', 'cardiovascular system');
});
