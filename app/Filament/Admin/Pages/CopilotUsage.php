<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Domains\AiAssistant\DTO\AiAssistantTurnLogFilterData;
use App\Domains\AiAssistant\Interface\Repositories\IAiAssistantTurnLogRepository;
use App\Domains\AiAssistant\Models\AiAssistantTurnLog;
use BackedEnum;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\WithPagination;
use Throwable;
use UnitEnum;

final class CopilotUsage extends Page
{
    use WithPagination;

    private const int DEFAULT_PER_PAGE = 10;

    private const int CHART_FALLBACK_DAYS = 30;

    /** @var list<int> */
    private const ALLOWED_PER_PAGE = [10, 25, 50];

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected static ?string $navigationLabel = 'Copilot Usage';

    protected static ?string $title = 'Copilot Usage';

    protected static ?int $navigationSort = 34;

    protected string $view = 'filament.admin.pages.copilot-usage';

    public string $search = '';

    public string $datePreset = 'all';

    public int $perPage = self::DEFAULT_PER_PAGE;

    private IAiAssistantTurnLogRepository $turnLogRepository;

    public function boot(IAiAssistantTurnLogRepository $turnLogRepository): void
    {
        $this->turnLogRepository = $turnLogRepository;
    }

    public function updatedSearch(string $value): void
    {
        $this->search = trim($value);
        $this->resetPage('copilotUsagePage');
    }

    public function updatedDatePreset(string $value): void
    {
        if (! in_array($value, ['all', 'last_7', 'last_30', 'last_90'], true)) {
            $this->datePreset = 'all';
        }

        $this->resetPage('copilotUsagePage');
    }

    public function updatedPerPage(mixed $value): void
    {
        $perPage = (int) $value;

        $this->perPage = in_array($perPage, self::ALLOWED_PER_PAGE, true)
            ? $perPage
            : self::DEFAULT_PER_PAGE;

        $this->resetPage('copilotUsagePage');
    }

    public function clearFilters(): void
    {
        $this->search = '';
        $this->datePreset = 'all';
        $this->perPage = self::DEFAULT_PER_PAGE;
        $this->resetPage('copilotUsagePage');
    }

    public function hasActiveFilters(): bool
    {
        return trim($this->search) !== '' || $this->datePreset !== 'all';
    }

    public function resetDetailsForm(): void
    {
        // Alpine draft details modal — no Livewire form state to clear.
    }

    public function gotoCopilotUsagePage(int|string $page): void
    {
        $this->setPage(max(1, (int) $page), 'copilotUsagePage');
    }

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $filters = $this->currentFilter();
        $logs = $this->turnLogRepository->paginate(
            $filters,
            $this->perPage,
            $this->getPage('copilotUsagePage'),
        );

        if ($logs->isEmpty() && $logs->total() > 0 && $this->getPage('copilotUsagePage') > 1) {
            $this->resetPage('copilotUsagePage');
            $logs = $this->turnLogRepository->paginate(
                $filters,
                $this->perPage,
                $this->getPage('copilotUsagePage'),
            );
        }

        $summary = $this->turnLogRepository->summarize($filters);
        $chartFilters = $this->chartFilter($filters);
        [$chartFrom, $chartTo] = [$chartFilters->dateFrom, $chartFilters->dateTo];

        return [
            'logs' => $logs,
            'detailRowsById' => $this->buildDetailRowsById($logs),
            'summary' => $summary,
            'chartWindowLabel' => $this->chartWindowLabel($chartFrom, $chartTo),
            'chartPayload' => $this->buildChartPayload($chartFilters, $chartFrom, $chartTo),
        ];
    }

    /**
     * @param  iterable<int, AiAssistantTurnLog>  $logs
     * @return array<string, array<string, mixed>>
     */
    private function buildDetailRowsById(iterable $logs): array
    {
        $rows = [];

        foreach ($logs as $log) {
            $rows[(string) $log->id] = $this->presentLog($log);
        }

        return $rows;
    }

    private function currentFilter(): AiAssistantTurnLogFilterData
    {
        [$from, $to] = $this->resolveDateRange($this->datePreset);

        return new AiAssistantTurnLogFilterData(
            search: trim($this->search),
            dateFrom: $from,
            dateTo: $to,
        );
    }

    private function chartFilter(AiAssistantTurnLogFilterData $filters): AiAssistantTurnLogFilterData
    {
        if ($filters->dateFrom !== null && $filters->dateTo !== null) {
            return $filters;
        }

        $today = CarbonImmutable::today();

        return new AiAssistantTurnLogFilterData(
            search: $filters->search,
            dateFrom: $today->subDays(self::CHART_FALLBACK_DAYS - 1)->startOfDay(),
            dateTo: $today->endOfDay(),
        );
    }

    private function chartWindowLabel(?CarbonInterface $from, ?CarbonInterface $to): string
    {
        if ($from === null || $to === null) {
            return 'Last '.self::CHART_FALLBACK_DAYS.' days';
        }

        return $from->format('M j, Y').' – '.$to->format('M j, Y');
    }

    /**
     * @return array{
     *     turns: array{labels: list<string>, values: list<int>},
     *     tokens: array{labels: list<string>, values: list<int>},
     *     therapists: array{labels: list<string>, values: list<int>}
     * }
     */
    private function buildChartPayload(
        AiAssistantTurnLogFilterData $chartFilters,
        ?CarbonInterface $from,
        ?CarbonInterface $to,
    ): array {
        $daily = $this->turnLogRepository->dailyMetrics($chartFilters);
        $byDate = [];

        foreach ($daily as $row) {
            $byDate[$row['date']] = $row;
        }

        $labels = [];
        $turns = [];
        $tokens = [];

        if ($from !== null && $to !== null) {
            $cursor = CarbonImmutable::parse($from->toDateString())->startOfDay();
            $end = CarbonImmutable::parse($to->toDateString())->startOfDay();

            while ($cursor->lte($end)) {
                $key = $cursor->format('Y-m-d');
                $labels[] = $cursor->format('M j');
                $turns[] = (int) ($byDate[$key]['turns'] ?? 0);
                $tokens[] = (int) ($byDate[$key]['tokens'] ?? 0);
                $cursor = $cursor->addDay();
            }
        }

        $therapists = $this->turnLogRepository->topTherapistsByTurns($chartFilters, 10);

        return [
            'turns' => [
                'labels' => $labels,
                'values' => $turns,
            ],
            'tokens' => [
                'labels' => $labels,
                'values' => $tokens,
            ],
            'therapists' => [
                'labels' => array_map(
                    static fn (array $row): string => 'T'.$row['therapist_id'],
                    $therapists,
                ),
                'values' => array_map(
                    static fn (array $row): int => $row['turns'],
                    $therapists,
                ),
            ],
        ];
    }

    /**
     * @return array{0: CarbonImmutable|null, 1: CarbonImmutable|null}
     */
    private function resolveDateRange(string $preset): array
    {
        $days = match ($preset) {
            'last_7' => 7,
            'last_30' => 30,
            'last_90' => 90,
            default => null,
        };

        if ($days === null) {
            return [null, null];
        }

        try {
            $today = CarbonImmutable::today();

            return [$today->subDays($days - 1)->startOfDay(), $today->endOfDay()];
        } catch (Throwable) {
            return [null, null];
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function presentLog(AiAssistantTurnLog $log): array
    {
        return [
            'id' => (int) $log->id,
            'chat_session_id' => (string) $log->chat_session_id,
            'therapist_id' => (int) $log->therapist_id,
            'prompt' => (string) ($log->prompt ?? ''),
            'response' => (string) ($log->response ?? ''),
            'prompt_tokens' => (int) $log->prompt_tokens,
            'response_tokens' => (int) $log->response_tokens,
            'total_tokens' => (int) $log->total_tokens,
            'duration_ms' => (int) $log->duration_ms,
            'tool_domain' => $log->tool_domain !== null ? (string) $log->tool_domain : null,
            'tools_loaded' => (int) ($log->tools_loaded ?? 0),
            'llm_calls' => (int) ($log->llm_calls ?? 0),
            'tool_profile' => $log->tool_profile !== null ? (string) $log->tool_profile : null,
            'tool_schema_tokens' => (int) ($log->tool_schema_tokens ?? 0),
            'tool_result_tokens' => (int) ($log->tool_result_tokens ?? 0),
            'response_strategy' => $log->response_strategy !== null ? (string) $log->response_strategy : null,
            'created_at' => $log->created_at?->format('Y-m-d H:i:s') ?? '',
            'created_at_iso' => $log->created_at?->toIso8601String() ?? '',
        ];
    }
}
