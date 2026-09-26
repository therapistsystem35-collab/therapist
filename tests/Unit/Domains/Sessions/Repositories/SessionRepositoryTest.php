<?php

declare(strict_types=1);

use App\Domains\Injuries\Models\Injury;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Sessions\Repositories\SessionRepository;

it('does not list sessions belonging to a different case', function () {
    $case1 = Injury::factory()->create();
    $case2 = Injury::factory()->create();
    $session = WorkoutSession::factory()->create(['injury_id' => $case1->id]);

    $results = app(SessionRepository::class)->listForCase((int) $case2->id);

    expect($results->pluck('id'))->not->toContain($session->id);
});

it('returns sessions for the correct case', function () {
    $case = Injury::factory()->create();
    $session = WorkoutSession::factory()->create(['injury_id' => $case->id]);

    $results = app(SessionRepository::class)->listForCase((int) $case->id);

    expect($results->pluck('id'))->toContain($session->id);
});

it('returns null when session id does not exist', function () {
    expect(app(SessionRepository::class)->findById(999999))->toBeNull();
});

it('finds a session by id regardless of case context', function () {
    $case1 = Injury::factory()->create();
    $case2 = Injury::factory()->create();
    $session = WorkoutSession::factory()->create(['injury_id' => $case1->id]);

    $found = app(SessionRepository::class)->findById((int) $session->id);

    expect($found)->not->toBeNull()
        ->and($found->injury_id)->toBe($case1->id)
        ->and($found->injury_id)->not->toBe($case2->id);
});

it('returns the correct session count for a case', function () {
    $case = Injury::factory()->create();
    WorkoutSession::factory()->count(2)->create(['injury_id' => $case->id]);

    expect(app(SessionRepository::class)->listForCase((int) $case->id))->toHaveCount(2);
});

it('listForCase omits encrypted bulk text columns from hydration', function (): void {
    $case = Injury::factory()->create();
    WorkoutSession::factory()->create([
        'injury_id' => $case->id,
        'notes' => 'Secret notes that must not hydrate on list',
        'feedback' => 'Secret feedback',
        'treatment' => 'Secret treatment',
        'progression_evaluation' => 'Improving',
        'pain_level_before' => 4,
        'pain_level_after' => 2,
    ]);

    $session = app(SessionRepository::class)->listForCase((int) $case->id)->sole();
    $attributes = $session->getAttributes();

    expect($attributes)->not->toHaveKey('notes')
        ->and($attributes)->not->toHaveKey('feedback')
        ->and($attributes)->not->toHaveKey('treatment')
        ->and($attributes)->toHaveKey('progression_evaluation')
        ->and($attributes)->toHaveKey('pain_level_before')
        ->and((int) $session->case_ordinal)->toBe(1);
});

it('listForCase caps at CASE_LIST_MAX while keeping global ordinals on newest rows', function (): void {
    $case = Injury::factory()->create();
    $limit = SessionRepository::CASE_LIST_MAX;
    $total = $limit + 5;

    WorkoutSession::factory()
        ->count($total)
        ->sequence(fn ($sequence): array => [
            'injury_id' => $case->id,
            'session_date' => now()->subDays($total - $sequence->index)->toDateString(),
        ])
        ->create();

    $sessions = app(SessionRepository::class)->listForCase((int) $case->id);

    expect($sessions)->toHaveCount($limit)
        ->and((int) $sessions->first()->case_ordinal)->toBe($total)
        ->and((int) $sessions->last()->case_ordinal)->toBe($total - $limit + 1);
});
