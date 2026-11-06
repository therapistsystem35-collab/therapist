<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Cases;

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Support\CaseBodyAreas;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Support\PhysicalExamSystemTemplates;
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
     */
    public function __construct(
        Injury $case,
        private readonly bool $closed,
        private readonly Collection $entries,
        private readonly Collection $sessions,
        private readonly Collection $assignableTemplates,
        private readonly bool $briefEnabled,
        private readonly CaseBriefUsageResource $usage,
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
        $severityKey = filled($case->severity) ? strtolower(trim((string) $case->severity)) : null;

        return [
            'patient_id' => $patientId,
            'case_id' => $caseId,
            'patient_name' => $patient?->fullName() ?? '',
            'title' => (string) ($case->title ?? 'Case Detail'),
            'closed' => $this->closed,
            'status' => (string) $case->status,
            'status_label' => match ($case->status) {
                'active' => 'Active',
                'on_hold' => 'On Hold',
                'closed' => 'Closed',
                default => filled($case->status) ? ucfirst(str_replace('_', ' ', (string) $case->status)) : '—',
            },
            'injury_type' => $case->injury_type,
            'cause' => $case->cause,
            'diagnose' => $case->diagnose,
            'severity' => $severityKey,
            'severity_label' => match ($severityKey) {
                'severe' => 'Severe',
                'moderate' => 'Moderate',
                'mild' => 'Mild',
                default => null,
            },
            'body_area' => $case->body_area,
            'injury_date' => $case->injury_date?->format('Y-m-d'),
            'injury_date_label' => $case->injury_date?->format('M d, Y'),
            'end_date' => $case->end_date?->format('Y-m-d'),
            'end_date_label' => $case->end_date?->format('M d, Y'),
            'notes' => $case->notes,
            'discharge_summary' => $case->discharge_summary,
            'assessment_completed' => PhysicalExamSystemTemplates::isCompleted($this->entries),
            'body_areas' => CaseBodyAreas::values(),
            'referral' => $this->referral($patient),
            'referral_form' => [
                'reffered_by' => $patient?->reffered_by,
                'referred_date' => $patient?->referred_date?->format('Y-m-d'),
                'note' => $patient?->note,
                'pmh' => $patient?->pmh,
                'family_history' => $patient?->family_history,
                'general_health_status' => $patient?->general_health_status,
                'referral_medication' => $patient?->referral_medication,
                'diagnosis' => $patient?->diagnosis,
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
                'date_label' => $session->session_date?->format('M d, Y') ?? '—',
                'duration' => $session->duration_minutes,
                'pain_before' => $session->pain_level_before,
                'pain_after' => $session->pain_level_after,
            ])->values()->all(),
            'assessments' => CaseTemplateEntryRows::of($this->entries),
            'assignable_templates' => $this->assignableTemplates->map(static fn (Template $template): array => [
                'id' => EncryptedId::encode((int) $template->id),
                'name' => (string) $template->name,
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
     * @return list<array{label: string, value: string}>
     */
    private function referral(?Patient $patient): array
    {
        if ($patient === null) {
            return [];
        }

        return collect([
            ['label' => 'Referred by Dr.', 'value' => $patient->reffered_by],
            ['label' => 'Date of referral', 'value' => $patient->referred_date?->format('M d, Y')],
            ['label' => 'Chief Complaint', 'value' => $patient->note],
            ['label' => 'Past Medical History', 'value' => $patient->pmh],
            ['label' => 'Family History', 'value' => $patient->family_history],
            ['label' => 'General Health Status', 'value' => $patient->general_health_status],
            ['label' => 'Medication', 'value' => $patient->referral_medication],
            ['label' => 'Referral Diagnosis', 'value' => $patient->diagnosis],
        ])->filter(static fn (array $field): bool => filled($field['value']))
            ->map(static fn (array $field): array => [
                'label' => $field['label'],
                'value' => (string) $field['value'],
            ])->values()->all();
    }
}
