<?php

declare(strict_types=1);

use App\Domains\Injuries\Support\PhysiotherapyCaseCauses;

it('loads physiotherapy case causes from json data file', function (): void {
    $values = PhysiotherapyCaseCauses::values();

    expect($values)
        ->toBeArray()
        ->not->toBeEmpty()
        ->and($values)->toContain('Fall', 'Car accident', 'No known cause')
        ->and($values)->each->toBeString();
});
