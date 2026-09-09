<?php

declare(strict_types=1);

use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Sessions\Services\PainProgressionService;
use Illuminate\Support\Collection;

// ---------------------------------------------------------------------------
// Unit tests for PainProgressionService::buildChartPayload()
// Mirrors the gate tests in CaseSessionEmbedTest for the physio side.
// ---------------------------------------------------------------------------

function makeSession(array $attributes = []): WorkoutSession
{
    $session = new WorkoutSession;
    $session->id = $attributes['id'] ?? 1;
    $session->session_date = isset($attributes['session_date'])
        ? \Illuminate\Support\Carbon::parse($attributes['session_date'])
        : \Illuminate\Support\Carbon::parse('2026-01-01');
    $session->pain_level_before = $attributes['pain_level_before'] ?? null;
    $session->pain_level_after = $attributes['pain_level_after'] ?? null;
    $session->progression_evaluation = $attributes['progression_evaluation'] ?? null;

    return $session;
}

it('returns hasChart false when no sessions exist', function (): void {
    $payload = (new PainProgressionService)->buildChartPayload(new Collection);

    expect($payload['hasChart'])->toBeFalse()
        ->and($payload['points'])->toBeEmpty()
        ->and($payload['totalSessions'])->toBe(0)
        ->and($payload['sessionsWithPainData'])->toBe(0);
});

it('returns hasChart false when only one session has pain data', function (): void {
    $sessions = collect([
        makeSession(['id' => 1, 'pain_level_before' => 7, 'pain_level_after' => 4]),
        makeSession(['id' => 2, 'pain_level_before' => null, 'pain_level_after' => null]),
    ]);

    $payload = (new PainProgressionService)->buildChartPayload($sessions);

    expect($payload['hasChart'])->toBeFalse()
        ->and($payload['points'])->toHaveCount(1)
        ->and($payload['sessionsWithPainData'])->toBe(1)
        ->and($payload['totalSessions'])->toBe(2);
});

it('returns hasChart true when two or more sessions have pain data', function (): void {
    $sessions = collect([
        makeSession(['id' => 1, 'pain_level_before' => 6, 'pain_level_after' => 3]),
        makeSession(['id' => 2, 'pain_level_before' => 5, 'pain_level_after' => 2]),
    ]);

    $payload = (new PainProgressionService)->buildChartPayload($sessions);

    expect($payload['hasChart'])->toBeTrue()
        ->and($payload['points'])->toHaveCount(2);
});

it('counts a session with only pain_before as having pain data', function (): void {
    $sessions = collect([
        makeSession(['id' => 1, 'pain_level_before' => 5, 'pain_level_after' => null]),
        makeSession(['id' => 2, 'pain_level_before' => 4, 'pain_level_after' => null]),
    ]);

    $payload = (new PainProgressionService)->buildChartPayload($sessions);

    expect($payload['hasChart'])->toBeTrue()
        ->and($payload['points'][0]['before'])->toBe(5)
        ->and($payload['points'][0]['after'])->toBeNull()
        ->and($payload['points'][1]['before'])->toBe(4);
});

it('counts a session with only pain_after as having pain data', function (): void {
    $sessions = collect([
        makeSession(['id' => 1, 'pain_level_before' => null, 'pain_level_after' => 8]),
        makeSession(['id' => 2, 'pain_level_before' => null, 'pain_level_after' => 5]),
    ]);

    $payload = (new PainProgressionService)->buildChartPayload($sessions);

    expect($payload['hasChart'])->toBeTrue()
        ->and($payload['points'][0]['after'])->toBe(8)
        ->and($payload['points'][0]['before'])->toBeNull();
});

it('skips sessions where both pain values are null and does not count them', function (): void {
    $sessions = collect([
        makeSession(['id' => 1, 'pain_level_before' => 7, 'pain_level_after' => 4]),
        makeSession(['id' => 2, 'pain_level_before' => null, 'pain_level_after' => null]),
        makeSession(['id' => 3, 'pain_level_before' => 5, 'pain_level_after' => 3]),
    ]);

    $payload = (new PainProgressionService)->buildChartPayload($sessions);

    expect($payload['hasChart'])->toBeTrue()
        ->and($payload['points'])->toHaveCount(2)
        ->and($payload['sessionsWithPainData'])->toBe(2)
        ->and($payload['totalSessions'])->toBe(3);
});

it('sorts sessions chronologically and assigns positional ordinals', function (): void {
    // Intentionally pass sessions in reverse chronological order — service must sort ASC.
    $sessions = collect([
        makeSession(['id' => 3, 'session_date' => '2026-03-01', 'pain_level_before' => 4, 'pain_level_after' => 2]),
        makeSession(['id' => 1, 'session_date' => '2026-01-01', 'pain_level_before' => 8, 'pain_level_after' => 6]),
        makeSession(['id' => 2, 'session_date' => '2026-02-01', 'pain_level_before' => 6, 'pain_level_after' => 4]),
    ]);

    $payload = (new PainProgressionService)->buildChartPayload($sessions);

    expect($payload['points'])->toHaveCount(3)
        ->and($payload['points'][0]['ordinal'])->toBe(1)
        ->and($payload['points'][0]['before'])->toBe(8) // id=1 is earliest
        ->and($payload['points'][1]['ordinal'])->toBe(2)
        ->and($payload['points'][1]['before'])->toBe(6)
        ->and($payload['points'][2]['ordinal'])->toBe(3)
        ->and($payload['points'][2]['before'])->toBe(4);
});

it('includes progression_evaluation in points when filled', function (): void {
    $s = makeSession(['id' => 1, 'pain_level_before' => 5, 'pain_level_after' => 3]);
    $s->progression_evaluation = 'Improving';

    $s2 = makeSession(['id' => 2, 'session_date' => '2026-02-01', 'pain_level_before' => 4, 'pain_level_after' => 2]);

    $payload = (new PainProgressionService)->buildChartPayload(collect([$s, $s2]));

    expect($payload['points'][0]['progression'])->toBe('Improving')
        ->and($payload['points'][1]['progression'])->toBeNull();
});

it('formats the label as "Mon D" for each point', function (): void {
    $s1 = makeSession(['id' => 1, 'session_date' => '2026-06-15', 'pain_level_after' => 3]);
    $s2 = makeSession(['id' => 2, 'session_date' => '2026-07-04', 'pain_level_after' => 2]);

    $payload = (new PainProgressionService)->buildChartPayload(collect([$s1, $s2]));

    expect($payload['points'][0]['label'])->toBe('Jun 15')
        ->and($payload['points'][1]['label'])->toBe('Jul 4');
});

it('totalSessions counts all sessions regardless of pain data', function (): void {
    $sessions = collect([
        makeSession(['id' => 1]),
        makeSession(['id' => 2]),
        makeSession(['id' => 3, 'pain_level_after' => 5]),
        makeSession(['id' => 4, 'pain_level_after' => 3]),
    ]);

    $payload = (new PainProgressionService)->buildChartPayload($sessions);

    expect($payload['totalSessions'])->toBe(4)
        ->and($payload['sessionsWithPainData'])->toBe(2);
});
