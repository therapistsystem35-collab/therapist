<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Shell;

use App\Core\AgenticAi\DTO\CaseAgentBriefUsageSnapshot;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * GET /api/physio/brief-usage: sidebar usage meters (patients, storage, case briefs).
 *
 * @property-read CaseAgentBriefUsageSnapshot $briefs
 * @property-read array{
 *     patients: array{
 *         used: int,
 *         max: int|null,
 *         is_unlimited: bool,
 *         used_label: string,
 *         max_label: string,
 *         summary_label: string,
 *         percent: float|null,
 *     },
 *     storage: array{
 *         used_bytes: int,
 *         max_mb: int|null,
 *         is_unlimited: bool,
 *         used_label: string,
 *         max_label: string,
 *         summary_label: string,
 *         percent: float|null,
 *     },
 * } $quota
 */
final class BriefUsageResource extends JsonResource
{
    /**
     * @param  array{briefs: CaseAgentBriefUsageSnapshot, quota: array<string, mixed>}  $resource
     */
    public function __construct($resource)
    {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var CaseAgentBriefUsageSnapshot $briefs */
        $briefs = $this->resource['briefs'];
        /** @var array{patients: array<string, mixed>, storage: array<string, mixed>} $quota */
        $quota = $this->resource['quota'];
        $patients = $quota['patients'];
        $storage = $quota['storage'];

        return [
            'briefs' => [
                'enabled' => $briefs->enabled,
                'used' => $briefs->used,
                'limit' => $briefs->limit,
                'percent' => $briefs->percent,
            ],
            'patients' => [
                'used' => $patients['used'],
                'limit' => $patients['max'],
                'percent' => $patients['percent'],
                'is_unlimited' => $patients['is_unlimited'],
                'summary_label' => $patients['summary_label'],
            ],
            'storage' => [
                'used_label' => $storage['used_label'],
                'limit_label' => $storage['max_label'],
                'percent' => $storage['percent'],
                'is_unlimited' => $storage['is_unlimited'],
                'summary_label' => $storage['summary_label'],
            ],
        ];
    }
}
