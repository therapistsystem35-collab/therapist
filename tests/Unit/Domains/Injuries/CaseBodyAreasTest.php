<?php

declare(strict_types=1);

use App\Domains\Injuries\Support\CaseBodyAreas;

it('includes face as a selectable case body area', function (): void {
    expect(CaseBodyAreas::values())->toContain('Face');
});
