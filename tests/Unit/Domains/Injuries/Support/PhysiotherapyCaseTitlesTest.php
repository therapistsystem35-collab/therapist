<?php

declare(strict_types=1);

use App\Domains\Injuries\Support\PhysiotherapyCaseTitles;

it('loads physiotherapy case titles from json data file', function (): void {
    $values = PhysiotherapyCaseTitles::values();

    expect($values)
        ->toBeArray()
        ->not->toBeEmpty()
        ->and($values)->toContain('Left Neck Pain', 'Left Postoperative Knee Rehabilitation', 'Chronic Pain')
        ->and($values)->each->toBeString();
});
