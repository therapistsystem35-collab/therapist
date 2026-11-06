<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\CaseBriefLimits;

use App\Core\AgenticAi\DTO\CaseAgentBriefLimitRowData;
use App\Core\AgenticAi\Models\CaseAgentBriefLimit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * The admin AI brief limits page: one page of therapist limits, the therapists that can still be added,
 * the default and maximum limit, and the applied filters.
 */
final class CaseBriefLimitListResource extends JsonResource
{
    /**
     * @param  Collection<int, CaseAgentBriefLimitRowData>  $rows
     * @param  array<int, array<string, mixed>>  $eligibleTherapists  CaseAgentBriefLimitRepository::eligibleTherapistOptions()
     */
    public function __construct(
        private readonly Collection $rows,
        private readonly array $eligibleTherapists,
        private readonly int $defaultLimit,
        private readonly string $search,
        private readonly string $status,
    ) {
        parent::__construct($rows);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'rows' => $this->rows
                ->map(static fn (CaseAgentBriefLimitRowData $row): array => $row->toArray())
                ->values()
                ->all(),
            'eligible_therapists' => $this->eligibleTherapists,
            'default_limit' => $this->defaultLimit,
            'max_limit' => CaseAgentBriefLimit::MAX_LIMIT,
            'filters' => [
                'search' => $this->search,
                'status' => $this->status,
                'has_active_filters' => $this->search !== '' || $this->status !== 'all',
            ],
        ];
    }
}
