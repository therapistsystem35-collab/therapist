<?php

declare(strict_types=1);

use App\Domains\Sessions\DTO\CreateSessionData;

it('holds correct session values after construction', function () {
    $data = new CreateSessionData(
        injuryId: 5,
        therapistId: 10,
        sessionDate: '2026-05-01',
        durationMinutes: 60,
        painLevelBefore: 7,
        painLevelAfter: 4,
        progressionEvaluation: 'Improved',
        notes: 'Good compliance',
    );

    expect($data->injuryId)->toBe(5)
        ->and($data->therapistId)->toBe(10)
        ->and($data->sessionDate)->toBe('2026-05-01')
        ->and($data->durationMinutes)->toBe(60)
        ->and($data->notes)->toBe('Good compliance');
});

it('allows optional session fields to be null', function () {
    $data = new CreateSessionData(
        injuryId: 1,
        therapistId: 2,
        sessionDate: '2026-05-02',
        durationMinutes: null,
        painLevelBefore: null,
        painLevelAfter: null,
        progressionEvaluation: null,
        notes: null,
    );

    expect($data->durationMinutes)->toBeNull()
        ->and($data->notes)->toBeNull();
});
