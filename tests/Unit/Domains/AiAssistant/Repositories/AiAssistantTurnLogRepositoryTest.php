<?php

declare(strict_types=1);

use App\Domains\AiAssistant\DTO\AiAssistantTurnLogFilterData;
use App\Domains\AiAssistant\Interface\Repositories\IAiAssistantTurnLogRepository;
use App\Domains\AiAssistant\Models\AiAssistantTurnLog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

function seedTurnLog(array $overrides = []): AiAssistantTurnLog
{
    return AiAssistantTurnLog::query()->create(array_merge([
        'chat_session_id' => (string) Str::uuid(),
        'therapist_id' => 10,
        'prompt' => 'How many patients?',
        'response' => 'You have 3 patients.',
        'prompt_tokens' => 20,
        'response_tokens' => 10,
        'total_tokens' => 30,
        'duration_ms' => 400,
        'created_at' => now(),
    ], $overrides));
}

it('paginates turn logs newest first', function (): void {
    $older = seedTurnLog([
        'prompt' => 'Older prompt',
        'created_at' => now()->subHour(),
    ]);
    $newer = seedTurnLog([
        'prompt' => 'Newer prompt',
        'created_at' => now(),
    ]);

    $page = app(IAiAssistantTurnLogRepository::class)->paginate(
        new AiAssistantTurnLogFilterData,
        10,
        1,
    );

    expect($page->total())->toBe(2)
        ->and($page->items()[0]->id)->toBe($newer->id)
        ->and($page->items()[1]->id)->toBe($older->id);
});

it('filters turn logs by therapist id', function (): void {
    seedTurnLog(['therapist_id' => 42, 'prompt' => 'Keep me']);
    seedTurnLog(['therapist_id' => 99, 'prompt' => 'Hide me']);

    $page = app(IAiAssistantTurnLogRepository::class)->paginate(
        new AiAssistantTurnLogFilterData(search: '42'),
        10,
        1,
    );

    expect($page->total())->toBe(1)
        ->and($page->items()[0]->therapist_id)->toBe(42)
        ->and($page->items()[0]->prompt)->toBe('Keep me');
});

it('filters turn logs by chat session id fragment', function (): void {
    $keep = seedTurnLog([
        'chat_session_id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
        'prompt' => 'Session keep',
    ]);
    seedTurnLog([
        'chat_session_id' => '11111111-2222-3333-4444-555555555555',
        'prompt' => 'Session hide',
    ]);

    $page = app(IAiAssistantTurnLogRepository::class)->paginate(
        new AiAssistantTurnLogFilterData(search: 'eeeeeeeeeeee'),
        10,
        1,
    );

    expect($page->total())->toBe(1)
        ->and($page->items()[0]->id)->toBe($keep->id);
});

it('filters turn logs by date range', function (): void {
    seedTurnLog([
        'prompt' => 'Recent',
        'created_at' => CarbonImmutable::today()->subDays(2),
    ]);
    seedTurnLog([
        'prompt' => 'Old',
        'created_at' => CarbonImmutable::today()->subDays(40),
    ]);

    $from = CarbonImmutable::today()->subDays(6)->startOfDay();
    $to = CarbonImmutable::today()->endOfDay();

    $page = app(IAiAssistantTurnLogRepository::class)->paginate(
        new AiAssistantTurnLogFilterData(dateFrom: $from, dateTo: $to),
        10,
        1,
    );

    expect($page->total())->toBe(1)
        ->and($page->items()[0]->prompt)->toBe('Recent');
});

it('finds a turn log by id', function (): void {
    $log = seedTurnLog(['prompt' => 'Lookup me']);

    $found = app(IAiAssistantTurnLogRepository::class)->findById((int) $log->id);

    expect($found)->not->toBeNull()
        ->and($found->prompt)->toBe('Lookup me');
});

it('summarizes turn log metrics for filters', function (): void {
    $session = (string) Str::uuid();

    seedTurnLog([
        'chat_session_id' => $session,
        'therapist_id' => 7,
        'total_tokens' => 100,
        'duration_ms' => 200,
    ]);
    seedTurnLog([
        'chat_session_id' => $session,
        'therapist_id' => 7,
        'total_tokens' => 50,
        'duration_ms' => 400,
    ]);
    seedTurnLog([
        'therapist_id' => 8,
        'total_tokens' => 10,
        'duration_ms' => 100,
    ]);

    $summary = app(IAiAssistantTurnLogRepository::class)->summarize(
        new AiAssistantTurnLogFilterData(search: '7'),
    );

    expect($summary->totalTurns)->toBe(2)
        ->and($summary->totalTokens)->toBe(150)
        ->and($summary->uniqueSessions)->toBe(1)
        ->and($summary->uniqueTherapists)->toBe(1)
        ->and($summary->avgDurationMs)->toBe(300);
});

it('returns daily metrics and top therapists', function (): void {
    seedTurnLog([
        'therapist_id' => 1,
        'total_tokens' => 20,
        'created_at' => CarbonImmutable::today()->subDay()->setTime(10, 0),
    ]);
    seedTurnLog([
        'therapist_id' => 1,
        'total_tokens' => 30,
        'created_at' => CarbonImmutable::today()->setTime(11, 0),
    ]);
    seedTurnLog([
        'therapist_id' => 2,
        'total_tokens' => 5,
        'created_at' => CarbonImmutable::today()->setTime(12, 0),
    ]);

    $repo = app(IAiAssistantTurnLogRepository::class);
    $filters = new AiAssistantTurnLogFilterData(
        dateFrom: CarbonImmutable::today()->subDays(2)->startOfDay(),
        dateTo: CarbonImmutable::today()->endOfDay(),
    );

    $daily = $repo->dailyMetrics($filters);
    $top = $repo->topTherapistsByTurns($filters, 5);

    expect($daily)->not->toBeEmpty()
        ->and(collect($daily)->sum('turns'))->toBe(3)
        ->and(collect($daily)->sum('tokens'))->toBe(55)
        ->and($top[0]['therapist_id'])->toBe(1)
        ->and($top[0]['turns'])->toBe(2)
        ->and($top[1]['therapist_id'])->toBe(2)
        ->and($top[1]['turns'])->toBe(1);
});
