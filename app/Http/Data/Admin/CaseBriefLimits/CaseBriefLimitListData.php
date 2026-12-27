<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\CaseBriefLimits;

use App\Core\AgenticAi\DTO\CaseAgentBriefLimitRowData;
use App\Core\AgenticAi\Models\CaseAgentBriefLimit;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** GET /api/admin/ai-brief-limits: one page of the own limits, and what the add form needs. */
#[MapOutputName(SnakeCaseMapper::class)]
final class CaseBriefLimitListData extends Data
{
    /**
     * @param  list<CaseBriefLimitRowData>  $rows
     * @param  list<EligibleTherapistData>  $eligibleTherapists
     */
    public function __construct(
        public array $rows,
        public array $eligibleTherapists,
        public int $defaultLimit,
        public int $maxLimit,
        public CaseBriefLimitFiltersData $filters,
    ) {}

    /**
     * @param  list<CaseAgentBriefLimitRowData>  $rows
     * @param  list<array{id: string, label: string}>  $eligibleTherapists
     */
    public static function forPage(array $rows, array $eligibleTherapists, int $defaultLimit, string $search, string $status): self
    {
        return new self(
            rows: array_map(CaseBriefLimitRowData::forRow(...), $rows),
            eligibleTherapists: EligibleTherapistData::collect($eligibleTherapists),
            defaultLimit: $defaultLimit,
            maxLimit: CaseAgentBriefLimit::MAX_LIMIT,
            filters: new CaseBriefLimitFiltersData($search, $status, $search !== '' || $status !== 'all'),
        );
    }
}
