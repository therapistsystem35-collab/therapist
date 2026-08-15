<?php

declare(strict_types=1);

use App\Domains\Sessions\Support\SessionProgressionEvaluations;

it('exposes built-in session progression evaluation options', function (): void {
    $values = SessionProgressionEvaluations::values();

    expect($values)
        ->toBeArray()
        ->not->toBeEmpty()
        ->and($values)->toContain('Improving', 'Stable', 'Worsening', 'Not assessed')
        ->and($values)->each->toBeString();
});

it('keeps a legacy progression value when building edit options', function (): void {
    $options = SessionProgressionEvaluations::optionsFor('Steady improvement in mobility.');

    expect($options)
        ->toContain('Steady improvement in mobility.', 'Improving', 'Stable')
        ->and($options[0])->toBe('Steady improvement in mobility.');
});
