<?php

declare(strict_types=1);

use App\Domains\Injuries\Models\Injury;
use App\Domains\Sessions\Interface\Repositories\ISessionRepository;
use App\Domains\Sessions\Models\WorkoutSession;

it('does not list sessions belonging to a different case', function () {
    $case1 = Injury::factory()->create();
    $case2 = Injury::factory()->create();
    $session = WorkoutSession::factory()->create(['injury_id' => $case1->id]);

    $results = app(ISessionRepository::class)->listForCase((int) $case2->id);

    expect($results->pluck('id'))->not->toContain($session->id);
});

it('returns sessions for the correct case', function () {
    $case = Injury::factory()->create();
    $session = WorkoutSession::factory()->create(['injury_id' => $case->id]);

    $results = app(ISessionRepository::class)->listForCase((int) $case->id);

    expect($results->pluck('id'))->toContain($session->id);
});

it('returns null when session id does not exist', function () {
    expect(app(ISessionRepository::class)->findById(999999))->toBeNull();
});

it('finds a session by id regardless of case context', function () {
    $case1 = Injury::factory()->create();
    $case2 = Injury::factory()->create();
    $session = WorkoutSession::factory()->create(['injury_id' => $case1->id]);

    $found = app(ISessionRepository::class)->findById((int) $session->id);

    expect($found)->not->toBeNull()
        ->and($found->injury_id)->toBe($case1->id)
        ->and($found->injury_id)->not->toBe($case2->id);
});

it('returns the correct session count for a case', function () {
    $case = Injury::factory()->create();
    WorkoutSession::factory()->count(2)->create(['injury_id' => $case->id]);

    expect(app(ISessionRepository::class)->listForCase((int) $case->id))->toHaveCount(2);
});
