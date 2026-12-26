<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Shell;

use App\Core\AgenticAi\DTO\CaseAgentBriefUsageSnapshot;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * GET /api/physio/brief-usage: the sidebar "Case briefs" meter.
 *
 * @mixin CaseAgentBriefUsageSnapshot
 */
final class BriefUsageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var CaseAgentBriefUsageSnapshot $snapshot */
        $snapshot = $this->resource;

        return [
            'enabled' => $snapshot->enabled,
            'used' => $snapshot->used,
            'limit' => $snapshot->limit,
            'percent' => $snapshot->percent,
        ];
    }
}
