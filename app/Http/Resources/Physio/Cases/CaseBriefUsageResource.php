<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Cases;

use App\Core\AgenticAi\DTO\CaseAgentBriefUsageSnapshot;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The therapist's case brief requests: used of limit, for the brief sheet meter.
 *
 * @property CaseAgentBriefUsageSnapshot $resource
 */
final class CaseBriefUsageResource extends JsonResource
{
    public function __construct(CaseAgentBriefUsageSnapshot $usage)
    {
        parent::__construct($usage);
    }

    /**
     * @return array{used: int, limit: int, remaining: int, percent: int, enabled: bool}
     */
    public function toArray(Request $request): array
    {
        return [
            'used' => $this->resource->used,
            'limit' => $this->resource->limit,
            'remaining' => $this->resource->remaining,
            'percent' => $this->resource->percent,
            'enabled' => $this->resource->enabled,
        ];
    }
}
