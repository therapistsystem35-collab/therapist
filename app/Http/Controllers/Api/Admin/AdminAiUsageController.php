<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\AgenticAi\Models\CaseAgentBriefRequest;
use App\Core\AgenticAi\Services\AiUsageAdminService;
use App\Core\Support\CustomDateRange;
use App\Core\Support\CustomDateRangeException;
use App\Http\Controllers\Api\Admin\Support\AdminRecords;
use App\Http\Data\Admin\AiUsage\AiUsageData;
use App\Http\Resources\NumberedPageMeta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class AdminAiUsageController
{
    private const int PER_PAGE = 20;

    public function __construct(
        private readonly AiUsageAdminService $usage,
    ) {}

    public function index(Request $request): JsonResponse
    {
        AdminRecords::admin();
        Gate::authorize('viewAny', CaseAgentBriefRequest::class);

        $period = (string) $request->query('period', 'monthly');
        $label = (string) $request->query('label', 'all');
        $status = (string) $request->query('status', 'all');
        [$from, $to] = $this->dates($request);

        $filter = $this->usage->buildFilter($period, $from, $to, $label, $status);
        $page = max(1, (int) $request->query('page', 1));
        $requests = $this->usage->paginate($filter, $page, self::PER_PAGE);

        if ($requests->isEmpty() && $requests->total() > 0 && $page > 1) {
            $requests = $this->usage->paginate($filter, 1, self::PER_PAGE);
        }

        return new JsonResponse([
            'data' => AiUsageData::forPage(
                summary: $this->usage->getSummary($filter),
                dailyTokens: $this->usage->getDailyChart($filter),
                labelSplit: $this->usage->getLabelChart($filter),
                requests: $requests,
                hasAnyRequests: $this->usage->hasAnyRequests(),
                cacheSeconds: $this->usage->cacheTtlSeconds(),
                period: $period,
                dateFrom: $from,
                dateTo: $to,
                label: $label,
                status: $status,
            ),
            'meta' => NumberedPageMeta::of($requests),
        ]);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function dates(Request $request): array
    {
        try {
            return CustomDateRange::requirePair(
                (string) $request->query('date_from', ''),
                (string) $request->query('date_to', ''),
            );
        } catch (CustomDateRangeException $exception) {
            throw ValidationException::withMessages([
                'date_from' => $exception->getMessage(),
            ]);
        }
    }
}
