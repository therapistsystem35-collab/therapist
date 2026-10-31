<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Injury
 */
final class PhysioCaseListItemResource extends JsonResource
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
            'body_area' => $case->body_area !== null ? (string) $case->body_area : null,
            'severity' => $case->severity !== null ? (string) $case->severity : null,
            'cause' => $case->cause !== null ? (string) $case->cause : null,
            'injury_type' => $case->injury_type !== null ? (string) $case->injury_type : null,
            'injury_date' => $case->injury_date?->format('Y-m-d'),
            'end_date' => $case->end_date?->format('Y-m-d'),
            'status' => (string) ($case->status ?? 'active'),
            'created_at' => $case->created_at?->toIso8601String(),
        ];
    }
}
