<?php

declare(strict_types=1);

use App\Domains\Sessions\Interface\Services\ISessionService;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Sessions\Queries\GetCasePainChartQuery;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

it('returns hasChart false when there are fewer than 2 data points', function (): void {
    $service = Mockery::mock(ISessionService::class);
    $query = new GetCasePainChartQuery($service);

    $session = new WorkoutSession([
        'session_date' => Carbon::parse('2026-02-01'),
        'pain_level_before' => 5,
        'pain_level_after' => 3,
    ]);
    $session->id = 1;
    $session->setAttribute('case_ordinal', 1);

    $result = $query->execute(10, new Collection([$session]));

    expect($result['hasChart'])->toBeFalse()
        ->and($result['points'])->toHaveCount(1)
        ->and($result['points'][0]['label'])->toBe('Feb 1')
        ->and($result['points'][0]['ordinal'])->toBe(1)
        ->and($result['points'][0]['before'])->toBe(5)
        ->and($result['points'][0]['after'])->toBe(3);
});

it('returns hasChart true and sorted points when 2 or more points exist', function (): void {
    $service = Mockery::mock(ISessionService::class);
    $query = new GetCasePainChartQuery($service);

    $session1 = new WorkoutSession([
        'session_date' => Carbon::parse('2026-02-05'),
        'pain_level_before' => 6,
        'pain_level_after' => 4,
        'progression_evaluation' => 'improved',
    ]);
    $session1->id = 2;
    $session1->setAttribute('case_ordinal', 2);

    $session2 = new WorkoutSession([
        'session_date' => Carbon::parse('2026-02-01'),
        'pain_level_before' => 8,
        'pain_level_after' => 6,
        'progression_evaluation' => 'steady',
    ]);
    $session2->id = 1;
    $session2->setAttribute('case_ordinal', 1);

    // Pass in unordered collection
    $result = $query->execute(10, new Collection([$session1, $session2]));

    expect($result['hasChart'])->toBeTrue()
        ->and($result['points'])->toHaveCount(2)
        // Should be sorted by session_date asc
        ->and($result['points'][0]['label'])->toBe('Feb 1')
        ->and($result['points'][0]['before'])->toBe(8)
        ->and($result['points'][0]['after'])->toBe(6)
        ->and($result['points'][0]['progression'])->toBe('steady')
        ->and($result['points'][1]['label'])->toBe('Feb 5')
        ->and($result['points'][1]['before'])->toBe(6)
        ->and($result['points'][1]['after'])->toBe(4)
        ->and($result['points'][1]['progression'])->toBe('improved');
});

it('fetches sessions from sessionService when not provided', function (): void {
    $service = Mockery::mock(ISessionService::class);
    $service->shouldReceive('listForCase')->with(42)->andReturn(new Collection);

    $query = new GetCasePainChartQuery($service);
    $result = $query->execute(42);

    expect($result['hasChart'])->toBeFalse()
        ->and($result['points'])->toBeEmpty();
});
