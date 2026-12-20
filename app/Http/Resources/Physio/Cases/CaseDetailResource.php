<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Cases;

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
use App\Domains\Templates\Support\SystemTemplateText;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * The physio case page: case info, referral and activities (with their edit forms), pain map,
 * session cards, assessments, the templates that can be assigned, and the brief usage.
 *
 * @mixin Injury
 */
final class CaseDetailResource extends JsonResource
{
    /**
     * @param  Collection<int, FormEntry>  $entries
     * @param  Collection<int, WorkoutSession>  $sessions
     * @param  Collection<int, Template>  $assignableTemplates
     * @param  array<string, mixed>  $painProgression  PainProgressionService::buildChartPayload()
     */
    public function __construct(
        Injury $case,
        private readonly bool $closed,
        private readonly Collection $entries,
        private readonly Collection $sessions,
        private readonly Collection $assignableTemplates,
        private readonly bool $briefEnabled,
        private readonly CaseBriefUsageResource $usage,
        private readonly array $painProgression = [],
    ) {
        parent::__construct($case);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Injury $case */
        $case = $this->resource;
        $patient = $case->patient;
        $patientId = $patient !== null ? EncryptedId::encode((int) $patient->id) : '';
        $caseId = EncryptedId::encode((int) $case->id);
        $severity = CaseSeverity::tryFromLoose($case->severity);

        return [
            'patient_id' => $patientId,
            'case_id' => $caseId,
            'patient_name' => $patient?->fullName() ?? '',
            'title' => (string) ($case->title ?? 'Case Detail'),
            'closed' => $this->closed,
            'status' => (string) $case->status,
            'status_label' => CaseStatus::labelFor($case->status) ?: '—',
            'injury_type' => $case->injury_type,
            'cause' => $case->cause,
            'diagnose' => $case->diagnose,
            'severity' => $severity?->value,
            'severity_label' => $severity?->label(),
            'body_area' => $case->body_area,
            'injury_date' => $case->injury_date?->format('Y-m-d'),
            'injury_date_label' => $case->injury_date?->format(DisplayDate::PADDED),
            'end_date' => $case->end_date?->format('Y-m-d'),
            'end_date_label' => $case->end_date?->format(DisplayDate::PADDED),
            'notes' => $case->notes,
            'discharge_summary' => $case->discharge_summary,
            'assessment_completed' => PhysicalExamSystemTemplates::isCompleted($this->entries),
            'body_areas' => CaseBodyAreas::values(),
            'referral' => $this->referral($case),
            'referral_form' => [
                'reffered_by' => $case->referred_by_dr,
                'referred_date' => $case->date_of_referral?->format('Y-m-d'),
                'note' => $case->chief_complaint,
                'pmh' => $case->past_medical_history,
                'family_history' => $case->family_history,
                'general_health_status' => $case->general_health_status,
                'referral_medication' => $case->referral_medication,
                'diagnosis' => $case->referral_diagnosis,
            ],
            'activities' => [
                ['label' => 'Personal Activities', 'value' => $case->activities_personal],
                ['label' => 'Occupational / Work Activities', 'value' => $case->activities_work],
                ['label' => 'Leisure Activities', 'value' => $case->activities_leisure],
                ['label' => 'Assistive / Adaptive Devices', 'value' => $case->activities_devices],
            ],
            'activities_form' => [
                'personal' => $case->activities_personal,
                'work' => $case->activities_work,
                'leisure' => $case->activities_leisure,
                'devices' => $case->activities_devices,
            ],
            'pain_points' => $case->painPoints->map(static fn ($point): array => [
                'x' => (float) $point->x,
                'y' => (float) $point->y,
                'severity' => (string) $point->severity,
            ])->values()->all(),
            'sessions' => $this->sessions->map(static fn (WorkoutSession $session): array => [
                'id' => EncryptedId::encode((int) $session->id),
                'date' => $session->session_date?->format('Y-m-d'),
                'date_label' => $session->session_date?->format(DisplayDate::PADDED) ?? '—',
                'duration' => $session->duration_minutes,
                'pain_before' => $session->pain_level_before,
                'pain_after' => $session->pain_level_after,
                'case_ordinal' => $session->getAttribute('case_ordinal') !== null ? (int) $session->getAttribute('case_ordinal') : null,
            ])->values()->all(),
            'pain_progression' => $this->painProgression,
            'physical_exam' => $this->physicalExam(),
            'assessments' => CaseTemplateEntryRows::of($this->entries),
            'assignable_templates' => $this->assignableTemplates->map(static fn (Template $template): array => [
                'id' => EncryptedId::encode((int) $template->id),
                'name' => SystemTemplateText::name($template),
            ])->values()->all(),
            'links' => [
                'profile' => '/physio-dashboard/patients/profile?patient_id='.rawurlencode($patientId),
                'documents' => '/physio-dashboard/patients/case-documents?patient_id='.rawurlencode($patientId).'&case_id='.rawurlencode($caseId),
                'patients' => '/physio-dashboard/patients',
            ],
            'brief_enabled' => $this->briefEnabled,
            'usage' => $this->usage->resolve($request),
        ];
    }

    /**
     * Inspection / palpation text and whether a ROM grid was recorded (Exam tab).
     *
     * @return array{inspection: string|null, palpation: string|null, rom_strength_recorded: bool, has_any_data: bool}
     */
    private function physicalExam(): array
    {
        $summary = PhysicalExamSystemTemplates::summarize($this->entries);

        return [
            'inspection' => $summary['inspection'],
            'palpation' => $summary['palpation'],
            'rom_strength_recorded' => $summary['rom_strength_recorded'],
            'has_any_data' => $summary['has_any_data'],
        ];
    }

    /**
     * @return list<array{label: string, value: string}>
     */
    private function referral(Injury $case): array
    {
        return collect([
            ['label' => 'Referred by Dr.', 'value' => $case->referred_by_dr],
            ['label' => 'Date of referral', 'value' => $case->date_of_referral?->format(DisplayDate::PADDED)],
            ['label' => 'Chief Complaint', 'value' => $case->chief_complaint],
            ['label' => 'Past Medical History', 'value' => $case->past_medical_history],
            ['label' => 'Family History', 'value' => $case->family_history],
            ['label' => 'General Health Status', 'value' => $case->general_health_status],
            ['label' => 'Medication', 'value' => $case->referral_medication],
            ['label' => 'Referral Diagnosis', 'value' => $case->referral_diagnosis],
        ])->filter(static fn (array $field): bool => filled($field['value']))
            ->map(static fn (array $field): array => [
                'label' => $field['label'],
                'value' => (string) $field['value'],
            ])->values()->all();
    }
}
