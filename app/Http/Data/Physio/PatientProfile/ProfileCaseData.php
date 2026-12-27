<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\PatientProfile;

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Enums\CaseSeverity;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Support\CaseMutationGuard;
use App\Domains\Templates\Support\PhysicalExamSystemTemplates;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** One case on the patient profile. */
#[MapOutputName(SnakeCaseMapper::class)]
final class ProfileCaseData extends Data
{
    public function __construct(
        public string $id,
        public string $title,
        public ?string $cause,
        public ?string $bodyArea,
        public ?string $severity,
        public string $status,
        /** Y-m-d */
        public ?string $injuryDate,
        /** Y-m-d */
        public ?string $endDate,
        public ?string $diagnose,
        public ?string $injuryType,
        public ?string $notes,
        public ?string $dischargeSummary,
        /** A key: translate it, never print it. */
        public ProfileCaseAssessment $assessment,
        public bool $closed,
        public string $href,
    ) {}

    public static function forCase(Injury $case, string $patientId): self
    {
        $caseId = EncryptedId::encode((int) $case->id);

        return new self(
            id: $caseId,
            title: $case->title ?? '',
            cause: $case->cause,
            bodyArea: $case->body_area,
            severity: CaseSeverity::tryFromLoose($case->severity)?->value,
            status: (string) ($case->status ?? 'active'),
            injuryDate: $case->injury_date?->format('Y-m-d'),
            endDate: $case->end_date?->format('Y-m-d'),
            diagnose: $case->diagnose,
            injuryType: $case->injury_type,
            notes: $case->notes,
            dischargeSummary: $case->discharge_summary,
            assessment: PhysicalExamSystemTemplates::isCompleted($case->formEntries) ? ProfileCaseAssessment::Done : ProfileCaseAssessment::Pending,
            closed: CaseMutationGuard::isClosed($case),
            href: '/physio-dashboard/patients/case?patient_id='.$patientId.'&case_id='.$caseId,
        );
    }
}
