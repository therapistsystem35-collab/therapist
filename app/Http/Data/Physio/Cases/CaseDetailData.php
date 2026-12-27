<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Cases;

use App\Core\Support\DisplayDate;
use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Enums\CaseSeverity;
use App\Domains\Injuries\Enums\CaseStatus;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Support\CaseBodyAreas;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Support\PhysicalExamSystemTemplates;
use App\Http\Data\Shared\NamedOptionData;
use Illuminate\Support\Collection;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** GET /api/physio/patients/{patient}/cases/{case}: the case page. */
#[MapOutputName(SnakeCaseMapper::class)]
final class CaseDetailData extends Data
{
    /**
     * @param  list<string>  $bodyAreas
     * @param  list<CaseReferralFieldData>  $referral  only the filled fields
     * @param  list<CaseLabelledValueData>  $activities
     * @param  list<PainPointData>  $painPoints
     * @param  list<CaseSessionCardData>  $sessions
     * @param  list<CaseTemplateEntryData>  $assessments
     * @param  list<NamedOptionData>  $assignableTemplates
     */
    public function __construct(
        public string $patientId,
        public string $caseId,
        public string $patientName,
        public string $title,
        public bool $closed,
        public string $status,
        public string $statusLabel,
        public ?string $injuryType,
        public ?string $cause,
        public ?string $diagnose,
        public ?string $severity,
        public ?string $severityLabel,
        public ?string $bodyArea,
        public ?string $injuryDate,
        public ?string $injuryDateLabel,
        public ?string $endDate,
        public ?string $endDateLabel,
        public ?string $notes,
        public ?string $dischargeSummary,
        public bool $assessmentCompleted,
        public array $bodyAreas,
        public array $referral,
        public CaseReferralFormData $referralForm,
        public array $activities,
        public CaseActivitiesFormData $activitiesForm,
        public array $painPoints,
        public array $sessions,
        public PainProgressionData $painProgression,
        public CasePhysicalExamData $physicalExam,
        public array $assessments,
        public array $assignableTemplates,
        public CaseLinksData $links,
        public bool $briefEnabled,
        public CaseBriefUsageData $usage,
    ) {}

    /**
     * @param  Collection<int, FormEntry>  $entries
     * @param  Collection<int, WorkoutSession>  $sessions
     * @param  Collection<int, Template>  $assignableTemplates
     * @param  array<string, mixed>  $painProgression  PainProgressionService::buildChartPayload()
     */
    public static function forCase(
        Injury $case,
        bool $closed,
        Collection $entries,
        Collection $sessions,
        Collection $assignableTemplates,
        bool $briefEnabled,
        CaseBriefUsageData $usage,
        array $painProgression,
    ): self {
        $patient = $case->patient;
        $patientId = $patient !== null ? EncryptedId::encode((int) $patient->id) : '';
        $caseId = EncryptedId::encode((int) $case->id);
        $severity = CaseSeverity::tryFromLoose($case->severity);
        $exam = PhysicalExamSystemTemplates::summarize($entries);

        return new self(
            patientId: $patientId,
            caseId: $caseId,
            patientName: $patient?->fullName() ?? '',
            title: (string) ($case->title ?? 'Case Detail'),
            closed: $closed,
            status: (string) $case->status,
            statusLabel: CaseStatus::labelFor($case->status) ?: '—',
            injuryType: $case->injury_type,
            cause: $case->cause,
            diagnose: $case->diagnose,
            severity: $severity?->value,
            severityLabel: $severity?->label(),
            bodyArea: $case->body_area,
            injuryDate: $case->injury_date?->format('Y-m-d'),
            injuryDateLabel: $case->injury_date?->format(DisplayDate::PADDED),
            endDate: $case->end_date?->format('Y-m-d'),
            endDateLabel: $case->end_date?->format(DisplayDate::PADDED),
            notes: $case->notes,
            dischargeSummary: $case->discharge_summary,
            assessmentCompleted: PhysicalExamSystemTemplates::isCompleted($entries),
            bodyAreas: CaseBodyAreas::values(),
            referral: self::referral($case),
            referralForm: new CaseReferralFormData(
                refferedBy: $case->referred_by_dr,
                referredDate: $case->date_of_referral?->format('Y-m-d'),
                note: $case->chief_complaint,
                pmh: $case->past_medical_history,
                familyHistory: $case->family_history,
                generalHealthStatus: $case->general_health_status,
                referralMedication: $case->referral_medication,
                diagnosis: $case->referral_diagnosis,
            ),
            activities: [
                new CaseLabelledValueData('Personal Activities', $case->activities_personal),
                new CaseLabelledValueData('Occupational / Work Activities', $case->activities_work),
                new CaseLabelledValueData('Leisure Activities', $case->activities_leisure),
                new CaseLabelledValueData('Assistive / Adaptive Devices', $case->activities_devices),
            ],
            activitiesForm: new CaseActivitiesFormData(
                personal: $case->activities_personal,
                work: $case->activities_work,
                leisure: $case->activities_leisure,
                devices: $case->activities_devices,
            ),
            painPoints: $case->painPoints->map(static fn ($point): PainPointData => new PainPointData(
                x: (float) $point->x,
                y: (float) $point->y,
                severity: (string) $point->severity,
            ))->values()->all(),
            sessions: $sessions->map(static fn (WorkoutSession $session): CaseSessionCardData => CaseSessionCardData::forSession($session))->values()->all(),
            painProgression: PainProgressionData::from($painProgression),
            physicalExam: new CasePhysicalExamData(
                inspection: $exam['inspection'],
                palpation: $exam['palpation'],
                romStrengthRecorded: $exam['rom_strength_recorded'],
                hasAnyData: $exam['has_any_data'],
            ),
            assessments: CaseTemplateEntries::rows($entries),
            assignableTemplates: NamedOptionData::forTemplates($assignableTemplates),
            links: new CaseLinksData(
                profile: '/physio-dashboard/patients/profile?patient_id='.rawurlencode($patientId),
                documents: '/physio-dashboard/patients/case-documents?patient_id='.rawurlencode($patientId).'&case_id='.rawurlencode($caseId),
                patients: '/physio-dashboard/patients',
            ),
            briefEnabled: $briefEnabled,
            usage: $usage,
        );
    }

    /** @return list<CaseReferralFieldData> */
    private static function referral(Injury $case): array
    {
        $fields = [
            'Referred by Dr.' => $case->referred_by_dr,
            'Date of referral' => $case->date_of_referral?->format(DisplayDate::PADDED),
            'Chief Complaint' => $case->chief_complaint,
            'Past Medical History' => $case->past_medical_history,
            'Family History' => $case->family_history,
            'General Health Status' => $case->general_health_status,
            'Medication' => $case->referral_medication,
            'Referral Diagnosis' => $case->referral_diagnosis,
        ];
        $rows = [];

        foreach ($fields as $label => $value) {
            if (filled($value)) {
                $rows[] = new CaseReferralFieldData($label, (string) $value);
            }
        }

        return $rows;
    }
}
