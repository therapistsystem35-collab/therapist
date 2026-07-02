<?php

declare(strict_types=1);

use App\Domains\Injuries\Models\Injury;
use App\Domains\Sessions\Actions\CreateSessionAction;
use App\Domains\Sessions\DTO\CreateSessionData;
use App\Domains\Sessions\Models\WorkoutSession;
use Illuminate\Support\Facades\DB;

it('creates a workout session with correct fields', function () {
    $case = Injury::factory()->create([
        'injury_date' => '2026-01-01',
        'status' => 'active',
    ]);

    $data = new CreateSessionData(
        injuryId: (int) $case->id,
        therapistId: (int) $case->therapist_id,
        sessionDate: '2026-05-10',
        durationMinutes: 45,
        painLevelBefore: 6,
        painLevelAfter: 3,
        progressionEvaluation: 'Stable',
        notes: 'Session note',
    );

    $session = app(CreateSessionAction::class)->execute($data);

    expect($session)->toBeInstanceOf(WorkoutSession::class)
        ->and($session->injury_id)->toBe($case->id)
        ->and($session->duration_minutes)->toBe(45);
});

it('persists the session in the database', function () {
    $case = Injury::factory()->create([
        'injury_date' => '2026-01-01',
        'status' => 'active',
    ]);

    $data = new CreateSessionData(
        injuryId: (int) $case->id,
        therapistId: (int) $case->therapist_id,
        sessionDate: '2026-05-11',
        durationMinutes: null,
        painLevelBefore: null,
        painLevelAfter: null,
        progressionEvaluation: null,
        notes: null,
    );

    $session = app(CreateSessionAction::class)->execute($data);

    expect(DB::table('workout_sessions')->where('id', $session->id)->exists())->toBeTrue();
});

it('returns a WorkoutSession model instance', function () {
    $case = Injury::factory()->create([
        'injury_date' => '2026-01-01',
        'status' => 'active',
    ]);

    $data = new CreateSessionData(
        injuryId: (int) $case->id,
        therapistId: (int) $case->therapist_id,
        sessionDate: '2026-05-12',
        durationMinutes: null,
        painLevelBefore: null,
        painLevelAfter: null,
        progressionEvaluation: null,
        notes: null,
    );

    expect(app(CreateSessionAction::class)->execute($data))->toBeInstanceOf(WorkoutSession::class);
});
