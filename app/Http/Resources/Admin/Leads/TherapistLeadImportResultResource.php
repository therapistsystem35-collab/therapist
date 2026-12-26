<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Leads;

use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadImportResultData;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Step two of the lead import: what was done.
 */
final class TherapistLeadImportResultResource extends JsonResource
{
    public function __construct(private readonly TherapistLeadImportResultData $result)
    {
        parent::__construct($result);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'file_name' => $this->result->fileName,
            'batch' => $this->result->batch,
            'counts' => $this->result->counts(),
        ];
    }
}
