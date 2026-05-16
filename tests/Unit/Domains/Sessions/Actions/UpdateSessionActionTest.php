<?php

declare(strict_types=1);

use App\Domains\Sessions\Actions\UpdateSessionAction;
use App\Domains\Sessions\DTO\UpdateSessionData;
use App\Domains\Sessions\Models\WorkoutSession;

it('updates session fields in the database', function () {
    $session = WorkoutSession::factory()->create(['duration_minutes' => 30]);

    $data = new UpdateSessionData(
        sessionDate: '2026-06-01',
        durationMinutes: 50,
        painLevelBefore: 5,
        painLevelAfter: 2,
        progressionEvaluation: 'Better',
        notes: 'Updated',
    );

    $updated = app(UpdateSessionAction::class)->execute($session, $data);

    expect($updated->duration_minutes)->toBe(50)
        ->and($updated->notes)->toBe('Updated');
});

it('returns the updated WorkoutSession model', function () {
    $session = WorkoutSession::factory()->create();

    $data = new UpdateSessionData(
        sessionDate: '2026-06-02',
        durationMinutes: null,
        painLevelBefore: null,
        painLevelAfter: null,
        progressionEvaluation: null,
        notes: 'Only note',
    );

    expect(app(UpdateSessionAction::class)->execute($session, $data))->toBeInstanceOf(WorkoutSession::class);
});
