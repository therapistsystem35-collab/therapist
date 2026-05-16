<?php

declare(strict_types=1);

use App\Domains\Injuries\Actions\CloseCaseAction;
use App\Domains\Injuries\Models\Injury;

it('sets end_date when closing a case', function () {
    $case = Injury::factory()->create(['status' => 'active', 'end_date' => null]);

    app(CloseCaseAction::class)->execute($case);

    expect($case->fresh()->end_date)->not->toBeNull()
        ->and($case->fresh()->status)->toBe('closed');
});

it('returns the closed Injury model', function () {
    $case = Injury::factory()->create(['status' => 'active']);

    $result = app(CloseCaseAction::class)->execute($case);

    expect($result)->toBeInstanceOf(Injury::class)
        ->and($result->status)->toBe('closed');
});
