<?php

declare(strict_types=1);

use App\Core\AgenticAi\DTO\AiUsageSummaryData;
use App\Core\AgenticAi\Enums\CaseAgentBriefRequestStatus;
use App\Core\AgenticAi\Enums\CaseAgentBriefStatus;
use App\Core\AgenticAi\Models\CaseAgentBrief;
use App\Core\AgenticAi\Models\CaseAgentBriefRequest;
use App\Core\AgenticAi\Services\AiUsageAdminService;
use App\Core\AgenticAi\Support\AiUsageAdminCache;
use App\Domains\Injuries\Models\Injury;
use Illuminate\Support\Carbon;

it('summarizes tokens and busts cache after a new request is stored', function (): void {
    Carbon::setTestNow('2026-09-15 10:00:00');

    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->forPatient($patient)->create();
    $brief = CaseAgentBrief::query()->create([
        'injury_id' => $case->id,
        'patient_id' => $patient->id,
        'therapist_id' => $therapist->user_id,
        'status' => CaseAgentBriefStatus::Ready,
    ]);

    CaseAgentBriefRequest::query()->create([
        'case_agent_brief_id' => $brief->id,
        'injury_id' => $case->id,
        'patient_id' => $patient->id,
        'therapist_id' => $therapist->user_id,
        'label' => 'request_1',
        'model' => 'gpt-5.4-mini',
        'status' => CaseAgentBriefRequestStatus::Success,
        'duration_ms' => 800,
        'prompt_tokens' => 10,
        'completion_tokens' => 2,
        'total_tokens' => 12,
        'request_messages' => [['role' => 'user', 'content' => 'ping']],
        'response_body' => ['content' => 'pong'],
        'created_at' => now(),
    ]);

    $service = app(AiUsageAdminService::class);
    $filter = $service->buildFilter('monthly', '', '');
    $first = $service->getSummary($filter);

    expect($first['request_count'])->toBe(1)
        ->and($first['total_tokens'])->toBe(12);

    $versionBefore = AiUsageAdminCache::version();
    AiUsageAdminCache::bump();

    expect(AiUsageAdminCache::version())->toBe($versionBefore + 1);

    $daily = $service->getDailyChart($filter);
    $split = $service->getLabelChart($filter);

    expect($daily['has_data'])->toBeTrue()
        ->and($daily['requests'] ?? [])->not->toBeEmpty()
        ->and($split['has_data'])->toBeTrue()
        ->and($split['donut_data'][0]['label'] ?? null)->toBe('Clinical tools');

    Carbon::setTestNow();
});

it('ignores a stale cached summary DTO and still returns an array', function (): void {
    Carbon::setTestNow('2026-09-15 10:00:00');

    $service = app(AiUsageAdminService::class);
    $filter = $service->buildFilter('monthly', '', '');
    $key = sprintf(
        '%s:%d:summary:%s:all:all',
        AiUsageAdminCache::PREFIX,
        AiUsageAdminCache::version(),
        $filter->period->fingerprint(),
    );

    cache()->forever($key, new AiUsageSummaryData(
        requestCount: 99,
        successCount: 99,
        failedCount: 0,
        promptTokens: 1,
        completionTokens: 1,
        totalTokens: 2,
        therapistCount: 1,
        requestTrend: 'stale',
        requestTrendUp: false,
        tokenTrend: 'stale',
        tokenTrendUp: false,
    ));

    $summary = $service->getSummary($filter);

    expect($summary)->toBeArray()
        ->and($summary['request_count'])->toBe(0)
        ->and($summary['request_trend'] ?? null)->not->toBe('stale');

    Carbon::setTestNow();
});

it('does not plot future days as zeros in the daily chart', function (): void {
    Carbon::setTestNow('2026-09-15 10:00:00');

    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->forPatient($patient)->create();
    $brief = CaseAgentBrief::query()->create([
        'injury_id' => $case->id,
        'patient_id' => $patient->id,
        'therapist_id' => $therapist->user_id,
        'status' => CaseAgentBriefStatus::Ready,
    ]);
    CaseAgentBriefRequest::query()->create([
        'case_agent_brief_id' => $brief->id,
        'injury_id' => $case->id,
        'patient_id' => $patient->id,
        'therapist_id' => $therapist->user_id,
        'label' => 'request_1',
        'model' => 'gpt-5.4-mini',
        'status' => CaseAgentBriefRequestStatus::Success,
        'duration_ms' => 800,
        'prompt_tokens' => 10,
        'completion_tokens' => 2,
        'total_tokens' => 12,
        'request_messages' => [['role' => 'user', 'content' => 'ping']],
        'response_body' => ['content' => 'pong'],
        'created_at' => now(),
    ]);

    $service = app(AiUsageAdminService::class);
    $daily = $service->getDailyChart($service->buildFilter('monthly', '', ''));

    expect($daily['labels'])->toHaveCount(15)
        ->and(end($daily['labels']))->toBe('Sep 15')
        ->and(end($daily['requests']))->toBe(1);

    $yearly = $service->getDailyChart($service->buildFilter('yearly', '', ''));

    expect($yearly['labels'])->toHaveCount(9)
        ->and(end($yearly['labels']))->toBe('Sep 2026');

    Carbon::setTestNow();
});
