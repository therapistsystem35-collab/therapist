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
use App\Core\Support\BlankToNull;
use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Actions\CloseCaseAction;
use App\Domains\Injuries\Actions\DeleteCaseAction;
use App\Domains\Injuries\Actions\SavePainMapAction;
use App\Domains\Injuries\Actions\UpdateCaseReferralBackgroundAction;
use App\Domains\Injuries\DTO\SavePainMapData;
use App\Domains\Injuries\DTO\UpdateCaseReferralBackgroundData;
use App\Domains\Injuries\Exceptions\PainMapCannotBeSavedException;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Requests\UpdateCaseRules;
use App\Domains\Injuries\Services\InjuryService;
use App\Domains\Injuries\Services\PhysioCaseSessionGuard;
use App\Domains\Injuries\Support\CaseUpdateDataBuilder;
use App\Domains\Patients\Requests\UpdatePhysioPatientProfileRules;
use App\Domains\Patients\Services\RecentPatientsService;
use App\Domains\Sessions\Services\PainProgressionService;
use App\Domains\Sessions\Services\SessionService;
use App\Domains\Templates\DTO\AssignTemplateToCaseData;
use App\Domains\Templates\Exceptions\TemplateCannotBeAssignedException;
use App\Domains\Templates\Requests\AssignTemplateRules;
use App\Domains\Templates\Services\CaseProgressService;
use App\Domains\Templates\Services\FormEntryService;
use App\Domains\Templates\Services\TemplateService;
use App\Http\Controllers\Api\Physio\Support\PhysioRecords;
use App\Http\Data\Physio\Cases\CaseBriefData;
use App\Http\Data\Physio\Cases\CaseBriefUsageData;
use App\Http\Data\Physio\Cases\CaseDetailData;
use App\Http\Resources\MutationResultResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Physio case detail (F18). Field names are kept stable so a 422 matches the React modals.
 * Writes answer `{data: {updated: true}}`; the page refetches the case.
 */
final class PhysioCaseDetailController
{
    public function __construct(
        private readonly PhysioRecords $records,
        private readonly InjuryService $injuries,
        private readonly PhysioCaseSessionGuard $guard,
        private readonly SessionService $sessions,
        private readonly PainProgressionService $painProgression,
        private readonly FormEntryService $entries,
        private readonly TemplateService $templates,
        private readonly SavePainMapAction $painMap,
        private readonly DeleteCaseAction $deleteCase,
        private readonly UpdateCaseReferralBackgroundAction $activities,
        private readonly CaseAgentBriefRepository $briefs,
        private readonly CaseAgentBriefUsageRepository $briefUsage,
        private readonly CaseAgentBriefSheetQuery $briefSheet,
        private readonly QueueCaseAgentBriefAction $queueBrief,
    ) {}

    public function show(string $patient, string $case, RecentPatientsService $recent): JsonResponse
    {
        $record = $this->records->case($patient, $case);
        $record->loadMissing(['patient', 'painPoints']);
        $therapistId = (int) auth()->id();
        $patientId = (int) ($record->patient?->id ?? $record->patient_id);
        if ($patientId > 0) {
            $recent->record($therapistId, $patientId);
        }
        $sessions = $this->sessions->listForCase((int) $record->id);
        $usage = $this->briefUsage->snapshot($therapistId);

        return new JsonResponse(['data' => CaseDetailData::forCase(
            $record,
            closed: $this->guard->isCaseClosed($record),
            entries: $this->entries->listForCase((int) $record->id),
            sessions: $sessions,
            assignableTemplates: $this->templates->listAssignableToTherapist($therapistId, forCase: true),
            briefEnabled: $usage->enabled,
            usage: CaseBriefUsageData::forSnapshot($usage),
            painProgression: $this->painProgression->buildChartPayload($sessions),
        )]);
    }

    /**
     * The Progress tab: pain, ROM and strength series (read-only, same ownership check as show).
     */
    public function progress(string $patient, string $case, CaseProgressService $progress): JsonResponse
    {
        $record = $this->records->case($patient, $case);

        $sessions = $this->sessions->listForCase((int) $record->id);

        // The ROM and strength series are chart payloads, passed through as built.
        return new JsonResponse(['data' => [
            'pain' => $this->painProgression->buildChartPayload($sessions),
            ...$progress->build($record, $sessions),
        ]]);
    }

    public function updateInfo(Request $request, string $patient, string $case): JsonResponse
    {
        $record = $this->records->openCase($patient, $case);
        $validated = $request->validate(UpdateCaseRules::detailEditRules());
        $this->injuries->updateCase($record, CaseUpdateDataBuilder::fromInjury($record, [
            ...(array_key_exists('title', $validated) ? ['title' => trim((string) $validated['title'])] : []),
            ...(array_key_exists('injury_date', $validated) ? ['injuryDate' => (string) $validated['injury_date']] : []),
            'diagnose' => $validated['diagnose'] ?? null,
            'injuryType' => $validated['injury_type'] ?? null,
            'bodyArea' => $validated['body_area'],
            'severity' => filled($validated['severity'] ?? null) ? $validated['severity'] : null,
            'cause' => $validated['cause'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'status' => $validated['status'],
            'dischargeSummary' => $validated['discharge_summary'] ?? null,
        ]));

        return MutationResultResource::updated();
    }

    public function updateNotes(Request $request, string $patient, string $case): JsonResponse
    {
        $record = $this->records->openCase($patient, $case);
        $validated = $request->validate(UpdateCaseRules::detailNotesRules(), UpdateCaseRules::detailNotesMessages());
        $this->injuries->updateCase($record, CaseUpdateDataBuilder::fromInjury($record, [
            'notes' => BlankToNull::string($validated['notes'] ?? null),
        ]));

        return MutationResultResource::updated();
    }

    public function updateReferral(Request $request, string $patient, string $case): JsonResponse
    {
        $record = $this->records->openCase($patient, $case);
        Gate::authorize('update', $record);
        $validated = $request->validate(UpdateCaseRules::detailReferralRules());
        $this->activities->execute($record, new UpdateCaseReferralBackgroundData(
            referredByDr: BlankToNull::string($validated['reffered_by'] ?? null),
            dateOfReferral: BlankToNull::string($validated['referred_date'] ?? null),
            chiefComplaint: BlankToNull::string($validated['note'] ?? null),
            pastMedicalHistory: BlankToNull::string($validated['pmh'] ?? null),
            generalHealthStatus: BlankToNull::string($validated['general_health_status'] ?? null),
            activitiesPersonal: $record->activities_personal,
            activitiesWork: $record->activities_work,
            activitiesLeisure: $record->activities_leisure,
            activitiesDevices: $record->activities_devices,
            referralDiagnosis: BlankToNull::string($validated['diagnosis'] ?? null),
            familyHistory: BlankToNull::string($validated['family_history'] ?? null),
            referralMedication: BlankToNull::string($validated['referral_medication'] ?? null),
        ), auth()->id() !== null ? (int) auth()->id() : null);

        return MutationResultResource::updated();
    }

    public function updateActivities(Request $request, string $patient, string $case): JsonResponse
    {
        $record = $this->records->openCase($patient, $case);
        $validated = $request->validate(
            UpdatePhysioPatientProfileRules::caseDetailActivitiesRules(),
            UpdatePhysioPatientProfileRules::messages(),
        );
        $this->activities->execute($record, new UpdateCaseReferralBackgroundData(
            referredByDr: $record->referred_by_dr,
            dateOfReferral: $record->date_of_referral?->format('Y-m-d'),
            chiefComplaint: $record->chief_complaint,
            pastMedicalHistory: $record->past_medical_history,
            generalHealthStatus: $record->general_health_status,
            activitiesPersonal: $validated['activities_personal'] ?? null,
            activitiesWork: $validated['activities_work'] ?? null,
            activitiesLeisure: $validated['activities_leisure'] ?? null,
            activitiesDevices: $validated['activities_devices'] ?? null,
            referralDiagnosis: $record->referral_diagnosis,
            familyHistory: $record->family_history,
            referralMedication: $record->referral_medication,
        ), auth()->id() !== null ? (int) auth()->id() : null);

        return MutationResultResource::updated();
    }

    public function updateDischarge(Request $request, string $patient, string $case): JsonResponse
    {
        $record = $this->records->openCase($patient, $case);
        $validated = $request->validate(UpdateCaseRules::detailDischargeRules(), UpdateCaseRules::detailDischargeMessages());
        $this->injuries->updateCase($record, CaseUpdateDataBuilder::fromInjury($record, [
            'dischargeSummary' => BlankToNull::string($validated['discharge_summary'] ?? null),
        ]));

        return MutationResultResource::updated();
    }

    public function close(Request $request, string $patient, string $case, CloseCaseAction $closeCase): JsonResponse
    {
        $record = $this->records->openCase($patient, $case);
        Gate::authorize('close', $record);
        $validated = $request->validate(UpdateCaseRules::closeRules($record), UpdateCaseRules::closeMessages());
        $closeCase->execute($record, $validated['end_date']);

        return MutationResultResource::updated();
    }

    public function reopen(string $patient, string $case): JsonResponse
    {
        $record = $this->records->case($patient, $case, 'update');
        Gate::authorize('reopen', $record);
        $this->injuries->updateCase($record, CaseUpdateDataBuilder::fromInjury($record, [
            'status' => 'active',
            'endDate' => null,
        ]));

        return MutationResultResource::updated();
    }

    /** Answers where to go next: the patient profile, cases section. */
    public function destroy(Request $request, string $patient, string $case): JsonResponse
    {
        $record = $this->records->openCase($patient, $case);
        if ((string) $request->input('confirm') !== 'DELETE') {
            throw ValidationException::withMessages(['confirm' => 'Type DELETE to confirm.']);
        }
        Gate::authorize('delete', $record);
        $patientId = EncryptedId::encode((int) $record->patient?->id);
        $this->deleteCase->execute((int) $record->id);

        return MutationResultResource::of([
            'deleted' => true,
            'redirect' => '/physio-dashboard/patients/profile?patient_id='.rawurlencode($patientId).'#section-cases',
        ]);
    }

    public function savePainMap(Request $request, string $patient, string $case): JsonResponse
    {
        $record = $this->records->openCase($patient, $case, 'Cannot modify the pain map on a closed case.');
        $owner = $record->patient;
        abort_if($owner === null, 404);
        $validated = $request->validate(UpdateCaseRules::painMapRules());
        $points = array_map(static fn (array $point): array => [
            'x' => (float) $point['x'],
            'y' => (float) $point['y'],
            'severity' => (string) $point['severity'],
        ], $validated['points']);

        try {
            $this->painMap->execute(new SavePainMapData(
                injuryId: (int) $record->id,
                therapistUserId: (int) auth()->id(),
                patientUserId: (int) $owner->user_id,
                points: $points,
            ));
        } catch (PainMapCannotBeSavedException $exception) {
            throw ValidationException::withMessages(['points' => $exception->getMessage()]);
        }

        return MutationResultResource::updated();
    }

    public function assignTemplate(Request $request, string $patient, string $case): JsonResponse
    {
        $record = $this->records->openCase($patient, $case);
        $validated = $request->validate(AssignTemplateRules::rules());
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
            throw ValidationException::withMessages(['template_id' => $exception->getMessage()]);
        }

        return MutationResultResource::updated();
    }

    public function brief(string $patient, string $case): JsonResponse
    {
        return new JsonResponse(['data' => $this->briefSheet($this->records->case($patient, $case))]);
    }

    /** Answers the brief sheet with the queued brief. A closed case is a 422 on `case`, a used-up quota on `brief`. */
    public function startBrief(string $patient, string $case): JsonResponse
    {
        $record = $this->records->openCase($patient, $case, 'This case is closed.');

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
            throw ValidationException::withMessages(['brief' => $exception->getMessage()]);
        }

        return new JsonResponse(['data' => $this->briefSheet($record)]);
    }

    private function briefSheet(Injury $case): CaseBriefData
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

        return CaseBriefData::forView(
            $view,
            $this->usage(),
            $this->briefSheet->historyItems((int) $case->id, $therapistId, $view->atLimit),
        );
    }

    private function usage(): CaseBriefUsageData
    {
        return CaseBriefUsageData::forSnapshot($this->briefUsage->snapshot((int) auth()->id()));
    }
}
