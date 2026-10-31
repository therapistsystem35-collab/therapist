<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Thin case header for Batch F2 read — no session/docs/pain graph.
 *
 * @mixin Injury
 */
final class PhysioCaseOverviewResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Injury $case */
        $case = $this->resource;

        return [
            'id' => EncryptedId::encode((int) $case->id),
            'title' => (string) ($case->title ?? ''),
            'diagnose' => $case->diagnose !== null ? (string) $case->diagnose : null,
            'body_area' => $case->body_area !== null ? (string) $case->body_area : null,
            'severity' => $case->severity !== null ? (string) $case->severity : null,
            'cause' => $case->cause !== null ? (string) $case->cause : null,
            'injury_type' => $case->injury_type !== null ? (string) $case->injury_type : null,
            'injury_date' => $case->injury_date?->format('Y-m-d'),
            'end_date' => $case->end_date?->format('Y-m-d'),
            'status' => (string) ($case->status ?? 'active'),
            'notes' => $case->notes !== null ? (string) $case->notes : null,
            'created_at' => $case->created_at?->toIso8601String(),
            'updated_at' => $case->updated_at?->toIso8601String(),
        ];
    }
}
