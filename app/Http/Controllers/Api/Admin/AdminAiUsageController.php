<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\AgenticAi\Models\CaseAgentBriefRequest;
use App\Core\AgenticAi\Services\AiUsageAdminService;
use App\Core\Support\CustomDateRange;
use App\Core\Support\CustomDateRangeException;
use App\Core\Support\EncryptedId;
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
        abort_unless($request->user()?->isAdmin(), 403);
        Gate::authorize('viewAny', CaseAgentBriefRequest::class);

        $period = (string) $request->query('period', 'monthly');
        $label = (string) $request->query('label', 'all');
        $status = (string) $request->query('status', 'all');
        [$from, $to] = $this->dates($request);

        $filter = $this->usage->buildFilter($period, $from, $to, $label, $status);
        $page = max(1, (int) $request->query('page', 1));
        $requests = $this->usage->paginate($filter, $page, self::PER_PAGE);

        if ($requests->isEmpty() && $requests->total() > 0 && $page > 1) {
            $page = 1;
            $requests = $this->usage->paginate($filter, $page, self::PER_PAGE);
        }

        $seconds = $this->usage->cacheTtlSeconds();
        $minutes = (int) round($seconds / 60);

        return response()->json([
            'data' => [
                'summary' => $this->usage->getSummary($filter),
                'charts' => [
                    'daily_tokens' => $this->usage->getDailyChart($filter),
                    'label_split' => $this->usage->getLabelChart($filter),
                ],
                'requests' => collect($requests->items())
                    ->map(function (array $row): array {
                        $id = (int) ($row['id'] ?? 0);
                        unset($row['id']);
                        $row['id'] = $id > 0 ? EncryptedId::encode($id) : '';

                        return $row;
                    })
                    ->values()
                    ->all(),
                'has_any_requests' => $this->usage->hasAnyRequests(),
                'cache' => [
                    'seconds' => $seconds,
                    'label' => $minutes >= 1
                        ? 'Metrics cached for '.$minutes.' minute'.($minutes === 1 ? '' : 's')
                        : 'Metrics cached for '.$seconds.' seconds',
                ],
                'filters' => [
                    'period' => in_array($period, ['weekly', 'monthly', 'yearly'], true) ? $period : 'monthly',
                    'date_from' => $from,
                    'date_to' => $to,
                    'label' => in_array($label, ['all', 'request_1', 'request_2'], true) ? $label : 'all',
                    'status' => in_array($status, ['all', 'success', 'failed'], true) ? $status : 'all',
                    'has_active_filters' => $from !== ''
                        || $to !== ''
                        || ! in_array($label, ['', 'all'], true)
                        || ! in_array($status, ['', 'all'], true)
                        || (in_array($period, ['weekly', 'monthly', 'yearly'], true) ? $period : 'monthly') !== 'monthly',
                ],
                'period_label' => $from === '' || $to === ''
                    ? (in_array($period, ['weekly', 'monthly', 'yearly'], true) ? $period : 'monthly')
                    : $from.' to '.$to,
            ],
            'meta' => [
                'current_page' => $requests->currentPage(),
                'last_page' => $requests->lastPage(),
                'per_page' => $requests->perPage(),
                'total' => $requests->total(),
            ],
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
