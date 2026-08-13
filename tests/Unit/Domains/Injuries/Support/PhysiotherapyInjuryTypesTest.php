<?php

declare(strict_types=1);

use App\Domains\Injuries\Support\PhysiotherapyInjuryTypes;

it('loads physiotherapy injury types from json data file', function (): void {
    $values = PhysiotherapyInjuryTypes::values();

    expect($values)
        ->toBeArray()
        ->not->toBeEmpty()
        ->and($values)->toContain('Strain', 'Tendinopathy', 'Post-Surgical Rehabilitation', 'Other')
        ->and($values)->each->toBeString();
});
