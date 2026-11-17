<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\PatientProfile;

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Enums\CaseSeverity;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Support\CaseMutationGuard;
use App\Domains\Templates\Support\PhysicalExamSystemTemplates;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One row of the patient profile's case table; the edit modal reads the same fields. `assessment` is a
 * key (`done` | `pending`) the client translates.
 *
 * @mixin Injury
 */
final class PatientProfileCaseResource extends JsonResource
{
    public function __construct(Injury $case, private readonly string $patientId)
    {
        parent::__construct($case);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Injury $case */
        $case = $this->resource;
        $caseId = EncryptedId::encode((int) $case->id);

        return [
            'id' => $caseId,
            'title' => $case->title ?? '',
            'cause' => $case->cause,
            'body_area' => $case->body_area,
            'severity' => CaseSeverity::tryFromLoose($case->severity)?->value,
            'status' => (string) ($case->status ?? 'active'),
            'injury_date' => $case->injury_date?->format('Y-m-d'),
            'end_date' => $case->end_date?->format('Y-m-d'),
            'diagnose' => $case->diagnose,
            'injury_type' => $case->injury_type,
            'notes' => $case->notes,
            'discharge_summary' => $case->discharge_summary,
            'assessment' => PhysicalExamSystemTemplates::isCompleted($case->formEntries) ? 'done' : 'pending',
            'closed' => CaseMutationGuard::isClosed($case),
            'href' => '/physio-dashboard/patients/case?patient_id='.$this->patientId.'&case_id='.$caseId,
        ];
    }
}
