<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\AgenticAi\Actions\QueueCaseAgentBriefAction;
use App\Core\AgenticAi\DTO\LoadCaseAgentContextData;
use App\Core\AgenticAi\Exceptions\CaseAgentBriefCannotGenerateException;
use App\Core\AgenticAi\Exceptions\CaseAgentBriefLimitReachedException;
use App\Core\AgenticAi\Exceptions\CaseAgentBriefNotEnabledException;
use App\Core\AgenticAi\Models\CaseAgentBrief;
use App\Core\AgenticAi\Repositories\CaseAgentBriefRepository;
use App\Core\AgenticAi\Repositories\CaseAgentBriefUsageRepository;
use App\Core\AgenticAi\Services\CaseAgentBriefSheetQuery;
use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Actions\DeleteCaseAction;
use App\Domains\Injuries\Actions\SavePainMapAction;
use App\Domains\Injuries\Actions\UpdateCaseReferralBackgroundAction;
use App\Domains\Injuries\DTO\SavePainMapData;
use App\Domains\Injuries\DTO\UpdateCaseReferralBackgroundData;
use App\Domains\Injuries\Exceptions\InvalidCaseStateException;
use App\Domains\Injuries\Exceptions\PainMapCannotBeSavedException;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Requests\UpdateCaseRules;
use App\Domains\Injuries\Services\InjuryService;
use App\Domains\Injuries\Services\PhysioCaseSessionGuard;
use App\Domains\Injuries\Support\CaseBodyAreas;
use App\Domains\Injuries\Support\CaseUpdateDataBuilder;
use App\Domains\Patients\Actions\Patient\UpdatePatientProfileDetailsAction;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Requests\UpdatePhysioPatientProfileRules;
use App\Domains\Patients\Services\PatientService;
use App\Domains\Patients\Support\PatientProfileSectionAttributes;
use App\Domains\Sessions\Services\SessionService;
use App\Domains\Templates\DTO\AssignTemplateToCaseData;
use App\Domains\Templates\Exceptions\TemplateCannotBeAssignedException;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Services\FormEntryService;
use App\Domains\Templates\Services\TemplateService;
use App\Domains\Templates\Support\PhysicalExamSystemTemplates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Physio case detail (F18). Field names stay the Livewire names so a 422 matches the Blade modals.
 */
final class PhysioCaseDetailController
{
    public function __construct(
        private readonly PatientService $patients,
        private readonly InjuryService $injuries,
        private readonly PhysioCaseSessionGuard $guard,
        private readonly SessionService $sessions,
        private readonly FormEntryService $entries,
        private readonly TemplateService $templates,
        private readonly SavePainMapAction $painMap,
        private readonly DeleteCaseAction $deleteCase,
        private readonly UpdatePatientProfileDetailsAction $profileDetails,
        private readonly UpdateCaseReferralBackgroundAction $activities,
        private readonly CaseAgentBriefRepository $briefs,
        private readonly CaseAgentBriefUsageRepository $briefUsage,
        private readonly CaseAgentBriefSheetQuery $briefSheet,
        private readonly QueueCaseAgentBriefAction $queueBrief,
    ) {}

    public function show(string $patient, string $case): JsonResponse
    {
        return response()->json($this->payload($this->case($patient, $case)));
    }

    public function updateInfo(Request $request, string $patient, string $case): JsonResponse
    {
        $record = $this->open($patient, $case, 'This case is closed. Reopen the case to make changes.');
        $validated = $request->validate(
            UpdateCaseRules::detailEditRules('caseEdit'),
        );
        $saved = $this->injuries->updateCase($record, CaseUpdateDataBuilder::fromInjury($record, [
            'diagnose' => $validated['caseEdit_diagnose'] ?? null,
            'injuryType' => $validated['caseEdit_injury_type'] ?? null,
            'bodyArea' => $validated['caseEdit_body_area'],
            'severity' => filled($validated['caseEdit_severity'] ?? null) ? $validated['caseEdit_severity'] : null,
            'cause' => $validated['caseEdit_cause'] ?? null,
            'notes' => $validated['caseEdit_notes'] ?? null,
            'status' => $validated['caseEdit_status'],
            'dischargeSummary' => $validated['caseEdit_discharge_summary'] ?? null,
        ]));

        return response()->json([
            'data' => ['message' => 'Case info updated.'],
            'case' => $this->payload($saved),
        ]);
    }

    public function updateNotes(Request $request, string $patient, string $case): JsonResponse
    {
        $record = $this->open($patient, $case, 'This case is closed. Reopen the case to make changes.');
        $validated = $request->validate([
            'caseFieldEdit_notes' => UpdateCaseRules::notesRule(),
        ], [
            'caseFieldEdit_notes.max' => 'Notes cannot exceed 5,000 characters.',
        ]);
        $saved = $this->injuries->updateCase($record, CaseUpdateDataBuilder::fromInjury($record, [
            'notes' => $this->blank($validated['caseFieldEdit_notes'] ?? null),
        ]));

        return response()->json([
            'data' => ['message' => 'Notes updated.'],
            'case' => $this->payload($saved),
        ]);
    }

    public function updateReferral(Request $request, string $patient, string $case): JsonResponse
    {
        $record = $this->open($patient, $case, 'This case is closed. Reopen the case to make changes.');
        $owner = $record->patient;
        abort_if($owner === null, 404);
        Gate::authorize('update', $owner);
        $validated = $request->validate(
            UpdatePhysioPatientProfileRules::caseDetailReferralRules(),
            UpdatePhysioPatientProfileRules::messages(),
        );
        $this->profileDetails->executeAttributes($owner, PatientProfileSectionAttributes::onlyAllowed([
            'reffered_by' => $this->blank($validated['caseReferralEdit_reffered_by'] ?? null),
            'referred_date' => $this->blank($validated['caseReferralEdit_referred_date'] ?? null),
            'note' => $this->blank($validated['caseReferralEdit_note'] ?? null),
            'pmh' => $this->blank($validated['caseReferralEdit_pmh'] ?? null),
            'family_history' => $this->blank($validated['caseReferralEdit_family_history'] ?? null),
            'general_health_status' => $this->blank($validated['caseReferralEdit_general_health_status'] ?? null),
            'referral_medication' => $this->blank($validated['caseReferralEdit_referral_medication'] ?? null),
            'diagnosis' => $this->blank($validated['caseReferralEdit_diagnosis'] ?? null),
        ]));
        $record->unsetRelation('patient');

        return response()->json([
            'data' => ['message' => 'Referral updated.'],
            'case' => $this->payload($record),
        ]);
    }

    public function updateActivities(Request $request, string $patient, string $case): JsonResponse
    {
        $record = $this->open($patient, $case, 'This case is closed. Reopen the case to make changes.');
        $validated = $request->validate(
            UpdatePhysioPatientProfileRules::caseDetailActivitiesRules(),
            UpdatePhysioPatientProfileRules::messages(),
        );
        $saved = $this->activities->execute($record, new UpdateCaseReferralBackgroundData(
            referredByDr: $record->referred_by_dr,
            dateOfReferral: $record->date_of_referral?->format('Y-m-d'),
            chiefComplaint: $record->chief_complaint,
            pastMedicalHistory: $record->past_medical_history,
            generalHealthStatus: $record->general_health_status,
            activitiesPersonal: $validated['caseActivitiesEdit_activities_personal'] ?? null,
            activitiesWork: $validated['caseActivitiesEdit_activities_work'] ?? null,
            activitiesLeisure: $validated['caseActivitiesEdit_activities_leisure'] ?? null,
            activitiesDevices: $validated['caseActivitiesEdit_activities_devices'] ?? null,
        ), auth()->id() !== null ? (int) auth()->id() : null);

        return response()->json([
            'data' => ['message' => 'Activities updated.'],
            'case' => $this->payload($saved),
        ]);
    }

    public function updateDischarge(Request $request, string $patient, string $case): JsonResponse
    {
        $record = $this->open($patient, $case, 'This case is closed. Reopen the case to make changes.');
        $validated = $request->validate([
            'caseFieldEdit_discharge_summary' => UpdateCaseRules::dischargeSummaryRule(),
        ], [
            'caseFieldEdit_discharge_summary.max' => 'Discharge summary cannot exceed 5,000 characters.',
        ]);
        $saved = $this->injuries->updateCase($record, CaseUpdateDataBuilder::fromInjury($record, [
            'dischargeSummary' => $this->blank($validated['caseFieldEdit_discharge_summary'] ?? null),
        ]));

        return response()->json([
            'data' => ['message' => 'Discharge summary updated.'],
            'case' => $this->payload($saved),
        ]);
    }

    public function close(Request $request, string $patient, string $case): JsonResponse
    {
        $record = $this->open($patient, $case, 'This case is closed. Reopen the case to make changes.');
        Gate::authorize('close', $record);
        $rules = ['required', 'date'];
        if ($record->injury_date !== null) {
            $rules[] = 'after_or_equal:'.$record->injury_date->format('Y-m-d');
        }
        $validated = $request->validate([
            'closeCaseForm_end_date' => $rules,
        ], [
            'closeCaseForm_end_date.required' => 'End date is required when closing a case.',
            'closeCaseForm_end_date.after_or_equal' => 'End date cannot be before the case start date.',
        ]);
        $saved = $this->injuries->updateCase($record, CaseUpdateDataBuilder::fromInjury($record, [
            'status' => 'closed',
            'endDate' => $validated['closeCaseForm_end_date'],
        ]));

        return response()->json([
            'data' => ['message' => 'Case closed.'],
            'case' => $this->payload($saved),
        ]);
    }

    public function reopen(string $patient, string $case): JsonResponse
    {
        $record = $this->case($patient, $case, update: true);
        Gate::authorize('reopen', $record);
        $saved = $this->injuries->updateCase($record, CaseUpdateDataBuilder::fromInjury($record, [
            'status' => 'active',
            'endDate' => null,
        ]));

        return response()->json([
            'data' => ['message' => 'Case reopened.'],
            'case' => $this->payload($saved),
        ]);
    }

    public function destroy(Request $request, string $patient, string $case): JsonResponse
    {
        $record = $this->open($patient, $case, 'This case is closed. Reopen the case to make changes.');
        if ((string) $request->input('confirm') !== 'DELETE') {
            return response()->json([
                'message' => 'Type DELETE to confirm.',
                'errors' => ['confirm' => ['Type DELETE to confirm.']],
            ], 422);
        }
        Gate::authorize('delete', $record);
        $patientId = EncryptedId::encode((int) $record->patient?->id);
        $this->deleteCase->execute((int) $record->id);

        return response()->json([
            'data' => [
                'message' => 'Case deleted successfully.',
                'redirect' => '/physio-dashboard/patients/profile?patient_id='.rawurlencode($patientId).'#section-cases',
            ],
        ]);
    }

    public function savePainMap(Request $request, string $patient, string $case): JsonResponse
    {
        $record = $this->open($patient, $case, 'Cannot modify the pain map on a closed case.');
        $owner = $record->patient;
        abort_if($owner === null, 404);
        $validated = $request->validate([
            'points' => ['present', 'array'],
            'points.*.x' => ['required', 'numeric'],
            'points.*.y' => ['required', 'numeric'],
            'points.*.severity' => ['required', 'string'],
        ]);
        $points = array_map(static fn (array $point): array => [
            'x' => (float) $point['x'],
            'y' => (float) $point['y'],
            'severity' => (string) $point['severity'],
        ], $validated['points']);

        try {
            $saved = $this->painMap->execute(new SavePainMapData(
                injuryId: (int) $record->id,
                therapistUserId: (int) auth()->id(),
                patientUserId: (int) $owner->user_id,
                points: $points,
            ));
        } catch (PainMapCannotBeSavedException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json([
            'data' => ['message' => 'Pain map saved.'],
            'case' => $this->payload($saved),
        ]);
    }

    public function assignTemplate(Request $request, string $patient, string $case): JsonResponse
    {
        $record = $this->open($patient, $case, 'This case is closed. Reopen the case to make changes.');
        $validated = $request->validate([
            'template_id' => ['required', 'string'],
        ]);
        $template = $this->templates->findVisibleToTherapist(
            EncryptedId::decode($validated['template_id']),
            (int) auth()->id(),
        );
        abort_if($template === null, 404);

        try {
            $this->entries->assignToCase(new AssignTemplateToCaseData(
                templateId: (int) $template->id,
                injuryId: (int) $record->id,
                therapistUserId: (int) auth()->id(),
            ));
        } catch (TemplateCannotBeAssignedException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json([
            'data' => ['message' => 'Template assigned.'],
            'case' => $this->payload($record),
        ]);
    }

    public function brief(string $patient, string $case): JsonResponse
    {
        $record = $this->case($patient, $case);

        return response()->json($this->briefPayload($record));
    }

    public function startBrief(string $patient, string $case): JsonResponse
    {
        $record = $this->case($patient, $case, update: true);
        if ($this->guard->isCaseClosed($record)) {
            return response()->json(['message' => 'This case is closed.'], 422);
        }

        $existing = $this->briefs->findOwnedIdentity((int) $record->id, (int) auth()->id());
        if ($existing instanceof CaseAgentBrief) {
            Gate::authorize('update', $existing);
        } else {
            Gate::authorize('create', CaseAgentBrief::class);
        }

        $owner = $record->patient;
        abort_if($owner === null, 404);

        try {
            $this->queueBrief->execute(new LoadCaseAgentContextData(
                patientId: (int) $owner->id,
                caseId: (int) $record->id,
                actingTherapistId: (int) auth()->id(),
            ));
        } catch (CaseAgentBriefLimitReachedException|CaseAgentBriefCannotGenerateException|CaseAgentBriefNotEnabledException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json($this->briefPayload($record));
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Injury $case): array
    {
        $case->loadMissing(['patient', 'painPoints']);
        $patient = $case->patient;
        $entries = $this->entries->listForCase((int) $case->id);
        $sessions = $this->sessions->listForCase((int) $case->id);
        $patientId = $patient !== null ? EncryptedId::encode((int) $patient->id) : '';
        $caseId = EncryptedId::encode((int) $case->id);
        $closed = $this->guard->isCaseClosed($case);
        $severityKey = filled($case->severity) ? strtolower(trim((string) $case->severity)) : null;

        return [
            'patient_id' => $patientId,
            'case_id' => $caseId,
            'patient_name' => $patient?->fullName() ?? '',
            'title' => (string) ($case->title ?? 'Case Detail'),
            'closed' => $closed,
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
            'assessment_completed' => PhysicalExamSystemTemplates::isCompleted($entries),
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
            'sessions' => $sessions->map(static fn ($session): array => [
                'id' => EncryptedId::encode((int) $session->id),
                'date' => $session->session_date?->format('Y-m-d'),
                'date_label' => $session->session_date?->format('M d, Y') ?? '—',
                'duration' => $session->duration_minutes,
                'pain_before' => $session->pain_level_before,
                'pain_after' => $session->pain_level_after,
            ])->values()->all(),
            'assessments' => $entries->map(fn (FormEntry $entry): array => $this->entryRow($entry))->values()->all(),
            'assignable_templates' => $this->assignable(true),
            'links' => [
                'profile' => '/physio-dashboard/patients/profile?patient_id='.rawurlencode($patientId),
                'documents' => '/physio-dashboard/patients/case-documents?patient_id='.rawurlencode($patientId).'&case_id='.rawurlencode($caseId),
                'patients' => '/physio-dashboard/patients',
            ],
            'brief_enabled' => $this->briefUsage->isEnabled((int) auth()->id()),
            'usage' => $this->usage(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function briefPayload(Injury $case): array
    {
        $therapistId = (int) auth()->id();
        $brief = $this->briefs->findOwnedForSheet((int) $case->id, $therapistId);
        if ($brief instanceof CaseAgentBrief) {
            Gate::authorize('view', $brief);
        }
        $view = $this->briefSheet->view(
            (int) $case->id,
            $therapistId,
            $this->guard->isCaseClosed($case),
            'en',
            $brief,
        );

        return [
            'status' => $view->status,
            'failed_message' => $view->failedMessage,
            'can_generate' => $view->canGenerate,
            'generate_label' => $view->generateIdleLabel,
            'generate_busy_label' => $view->generateBusyLabel,
            'has_english' => $view->hasEnglish,
            'has_arabic' => $view->hasArabic,
            'sections_en' => $view->sectionsEn,
            'sections_ar' => $view->sectionsAr,
            'step_index' => $view->stepIndex,
            'at_limit' => $view->atLimit,
            'usage' => $this->usage(),
            'history' => $this->briefSheet->historyItems((int) $case->id, $therapistId, $view->atLimit),
        ];
    }

    /**
     * @return array{used: int, limit: int, remaining: int, percent: int, enabled: bool}
     */
    private function usage(): array
    {
        $usage = $this->briefUsage->snapshot((int) auth()->id());

        return [
            'used' => $usage->used,
            'limit' => $usage->limit,
            'remaining' => $usage->remaining,
            'percent' => $usage->percent,
            'enabled' => $usage->enabled,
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

    /**
     * @return array{id: string, name: string, filled: bool}
     */
    private function entryRow(FormEntry $entry): array
    {
        return [
            'id' => EncryptedId::encode((int) $entry->id),
            'name' => (string) ($entry->template?->name ?? 'Template'),
            'filled' => $entry->filled_at !== null,
        ];
    }

    /**
     * @return list<array{id: string, name: string}>
     */
    private function assignable(bool $forCase): array
    {
        return $this->templates->listVisibleToTherapist((int) auth()->id())
            ->filter(static function (Template $template) use ($forCase): bool {
                if (! $template->isActive()) {
                    return false;
                }

                return $forCase ? (bool) $template->applies_to_case : (bool) $template->applies_to_session;
            })
            ->map(static fn (Template $template): array => [
                'id' => EncryptedId::encode((int) $template->id),
                'name' => (string) $template->name,
            ])->values()->all();
    }

    private function open(string $patient, string $case, string $message): Injury
    {
        $record = $this->case($patient, $case, update: true);
        try {
            $this->guard->assertCaseOpen($record, $message);
        } catch (InvalidCaseStateException $exception) {
            throw ValidationException::withMessages(['case' => $exception->getMessage()]);
        }

        return $record;
    }

    private function case(string $patient, string $case, bool $update = false): Injury
    {
        $patientId = EncryptedId::decode($patient);
        $caseId = EncryptedId::decode($case);
        $therapistId = (int) auth()->id();
        $this->guard->authorizePatientOwnership($patientId, $therapistId);

        $record = $this->patients->findForTherapist($patientId, $therapistId);
        abort_if($record === null, 404);
        $record->loadMissing('user');
        abort_unless(auth()->user()?->can($update ? 'update' : 'view', $record) ?? false, 403);
        $this->guard->authorizeCaseBelongsToPatient($caseId, (int) $record->user_id);

        $injury = $this->injuries->findForPatient($caseId, (int) $record->user_id);
        abort_if($injury === null, 404);
        abort_unless((int) $injury->therapist_id === $therapistId, 403);
        abort_unless(auth()->user()?->can($update ? 'update' : 'view', $injury) ?? false, 403);
        $injury->setRelation('patient', $record);

        return $injury;
    }

    private function blank(mixed $value): ?string
    {
        $trimmed = trim((string) ($value ?? ''));

        return $trimmed === '' ? null : $trimmed;
    }
}
