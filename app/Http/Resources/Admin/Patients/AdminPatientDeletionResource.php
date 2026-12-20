<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Patients;

use App\Domains\Patients\DTO\Patient\PatientHardDeleteSummary;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What a permanent patient delete removes, for the confirm dialog. The numeric user id is never returned.
 */
final class AdminPatientDeletionResource extends JsonResource
{
    /**
     * @return array{lines: list<string>, requires_guardian_ack: bool, summary: array<string, mixed>}
     */
    public function toArray(Request $request): array
    {
        /** @var PatientHardDeleteSummary $summary */
        $summary = $this->resource;
        $payload = $summary->toArray();
        unset($payload['user_id']);

        return [
            'lines' => $summary->toSummaryLines(),
            'requires_guardian_ack' => $summary->isGuardianOfOthers(),
            'summary' => $payload,
        ];
    }
}
