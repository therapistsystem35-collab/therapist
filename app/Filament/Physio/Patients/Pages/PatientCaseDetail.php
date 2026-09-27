<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Pages;

use App\Core\AgenticAi\Repositories\CaseAgentBriefUsageRepository;
use App\Core\Support\EncryptedId;
use App\Core\Support\Traits\AuthorizesPhysioPatientAccess;
use App\Core\Support\Traits\DecryptsRouteIds;
use App\Domains\Injuries\Actions\DeleteCaseAction;
use App\Domains\Injuries\Actions\SavePainMapAction;
use App\Domains\Injuries\Actions\UpdateCaseAction;
use App\Domains\Injuries\Actions\UpdateCaseReferralBackgroundAction;
use App\Domains\Injuries\DTO\SavePainMapData;
use App\Domains\Injuries\DTO\UpdateCaseData;
use App\Domains\Injuries\DTO\UpdateCaseReferralBackgroundData;
use App\Domains\Injuries\Exceptions\PainMapCannotBeSavedException;
use App\Domains\Injuries\Interface\Services\IInjuryService;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Support\CaseBodyAreas;
use App\Domains\Patients\Actions\Patient\UpdatePatientProfileDetailsAction;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Requests\UpdatePhysioPatientProfileRequest;
use App\Domains\Patients\Support\PatientProfileSectionAttributes;
use App\Domains\Sessions\Actions\CreateSessionAction;
use App\Domains\Sessions\DTO\CreateSessionData;
use App\Domains\Sessions\Interface\Services\ISessionService;
use App\Domains\Sessions\Requests\SessionFormRules;
use App\Domains\Templates\Interface\Services\IFormEntryService;
use App\Domains\Templates\Support\PhysicalExamSystemTemplates;
use App\Filament\Concerns\NotifiesWithFilament;
use App\Filament\Physio\Concerns\BuildsPhysioPatientBreadcrumbs;
use App\Filament\Physio\Patients\Concerns\GuardsClosedPhysioCase;
use App\Filament\Physio\Patients\Concerns\ManagesAssignedTemplates;
use App\Filament\Physio\Patients\Concerns\ManagesCaseDocuments;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\WithFileUploads;

class PatientCaseDetail extends Page
{
    use AuthorizesPhysioPatientAccess;
    use BuildsPhysioPatientBreadcrumbs;
    use DecryptsRouteIds;
    use GuardsClosedPhysioCase;
    use ManagesAssignedTemplates;
    use ManagesCaseDocuments;
    use NotifiesWithFilament;
    use WithFileUploads;

    public string $encryptedPatientId = '';

    public string $encryptedCaseId = '';

    public bool $autoOpenAssign = false;

    /**
     * #[Locked] — security identifier. Set ONLY in mount() after the
     * encrypted query-string id has been decoded and patient + case
     * ownership has been authorised. Every mutating method reads
     * this property to re-fetch the live Patient/Injury via the
     * computed properties below; the models themselves are never
     * held on public properties (the Livewire snapshot would
     * otherwise let an attacker swap them to unrelated rows).
     */
    #[Locked]
    public int $patientId = 0;

    #[Locked]
    public int $caseId = 0;

    #[Locked]
    public bool $canUseCaseBrief = false;

    /**
     * #[Locked] — selected session for the embedded panel. Set only via
     * mount()/selectSession() after the session is confirmed to belong
     * to this case. Clients cannot wire:model this property.
     */
    #[Locked]
    public ?int $selectedSessionId = null;

    /** @var list<int> Session panel ids mounted and kept in DOM for this page visit. */
    public array $cachedSessionIds = [];

    public bool $sessionPanelLoading = false;

    public ?int $sessionPanelLoadingSessionId = null;

    private const SESSION_PREFETCH_RADIUS = 2;

    /** Max mounted session panels per case page visit (LRU eviction beyond this). */
    private const SESSION_CACHE_MAX_PANELS = 10;

    public bool $showSessionModal = false;

    public string $sessionForm_date = '';

    public ?int $sessionForm_duration = null;

    public ?int $sessionForm_pain_before = null;

    public ?int $sessionForm_pain_after = null;

    public ?string $sessionForm_progression = null;

    public ?string $sessionForm_notes = null;

    public ?string $sessionForm_feedback = null;

    public ?string $caseEdit_diagnose = null;

    public ?string $caseEdit_injury_type = null;

    public ?string $caseEdit_cause = null;

    public ?string $caseEdit_notes = null;

    public ?string $caseEdit_discharge_summary = null;

    public ?string $caseFieldEdit_notes = null;

    public ?string $caseFieldEdit_discharge_summary = null;

    public ?string $caseReferralEdit_reffered_by = null;

    public ?string $caseReferralEdit_referred_date = null;

    public ?string $caseReferralEdit_note = null;

    public ?string $caseReferralEdit_pmh = null;

    public ?string $caseReferralEdit_general_health_status = null;

    public ?string $caseReferralEdit_referral_medication = null;

    public ?string $caseReferralEdit_family_history = null;

    public ?string $caseReferralEdit_diagnosis = null;

    public ?string $caseActivitiesEdit_activities_personal = null;

    public ?string $caseActivitiesEdit_activities_work = null;

    public ?string $caseActivitiesEdit_activities_leisure = null;

    public ?string $caseActivitiesEdit_activities_devices = null;

    public ?string $caseEdit_status = null;

    public ?string $caseEdit_severity = null;

    public ?string $caseEdit_body_area = null;

    public string $closeCaseForm_end_date = '';

    public bool $showDeleteCaseModal = false;

    public string $deleteConfirmText = '';

    public bool $showPainMapModal = false;

    /**
     * @var array<int, array{view: string, x: float, y: float, severity: string}>
     */
    public array $painMapPoints = [];

    protected static ?string $slug = 'patients/case';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.physio.patients.cases.detail';

    protected static ?string $title = '';

    protected ?string $heading = '';

    protected ?string $subheading = '';

    public static function canAccess(): bool
    {
        return auth()->user()?->isPhysioTherapist() ?? false;
    }

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $patientId = $this->decryptPatientId();
        $caseId = $this->decryptCaseId();

        $this->encryptedPatientId = $this->encryptedPatientIdFromRequest($patientId);
        $this->encryptedCaseId = EncryptedId::encode($caseId);

        $this->authorizePatientOwnership($patientId);

        $patient = app(IPatientService::class)
            ->findForTherapist($patientId, $this->therapistUserId());

        if (! $patient) {
            abort(404);
        }

        $this->authorizeCaseBelongsToPatient($caseId, (int) $patient->user_id);

        $case = app(IInjuryService::class)
            ->findForPatient($caseId, $patient->user_id);

        if (! $case) {
            abort(404);
        }

        $this->patientId = (int) $patient->id;
        $this->caseId = (int) $case->id;
        $this->canUseCaseBrief = app(CaseAgentBriefUsageRepository::class)
            ->isEnabled($this->therapistUserId());

        $this->initCaseEditFields($case);
        $this->initializeAssignedTemplateSupport();
        $this->resolveInitialSelectedSession();

        $this->autoOpenAssign = request()->query('action') === 'assign'
            && $case->status !== 'closed';
    }

    protected function templateAssignmentContext(): string
    {
        return 'case';
    }

    protected function templateAssignmentTargetId(): int
    {
        return $this->caseId;
    }

    protected function assignedTemplatesList(): EloquentCollection
    {
        if ($this->caseId <= 0) {
            return new EloquentCollection;
        }

        return app(IFormEntryService::class)->listForCase($this->caseId);
    }

    public function selectSession(int $sessionId): void
    {
        if ($sessionId <= 0 || $this->caseId <= 0) {
            return;
        }

        if ($this->selectedSessionId === $sessionId) {
            $this->selectedSessionId = null;
            $this->sessionPanelLoading = false;
            $this->sessionPanelLoadingSessionId = null;

            return;
        }

        $session = app(ISessionService::class)->findById($sessionId);

        if ($session === null || (int) $session->injury_id !== $this->caseId) {
            return;
        }

        $wasCached = $this->isSessionPanelCached($sessionId);
        $this->cacheSessionPanel($sessionId);

        // Panels are not in the DOM while selectedSessionId is null, so a
        // cached id still needs a fresh nested mount after deselect.
        $needsFreshMount = $this->selectedSessionId === null || ! $wasCached;
        $this->sessionPanelLoading = $needsFreshMount;
        $this->sessionPanelLoadingSessionId = $needsFreshMount ? $sessionId : null;
        $this->selectedSessionId = (int) $session->id;
        $this->dispatch('session-carousel-scroll-to', sessionId: $this->selectedSessionId);

        if ($wasCached && ! $needsFreshMount) {
            $this->prefetchAdjacentSessions($this->selectedSessionId);
        }
    }

    public function prefetchAdjacentSessions(?int $centerSessionId = null): void
    {
        $center = $centerSessionId ?? $this->selectedSessionId;

        if ($center === null || $center <= 0) {
            return;
        }

        $sessionIds = $this->sessions
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->values()
            ->all();

        if ($sessionIds === []) {
            return;
        }

        $index = array_search($center, $sessionIds, true);

        if ($index === false) {
            return;
        }

        $start = max(0, $index - self::SESSION_PREFETCH_RADIUS);
        $end = min(count($sessionIds) - 1, $index + self::SESSION_PREFETCH_RADIUS);

        for ($i = $start; $i <= $end; $i++) {
            $this->cacheSessionPanel($sessionIds[$i]);
        }
    }

    #[On('session-panel-mounted')]
    public function onSessionPanelMounted(int $sessionId): void
    {
        if ($this->sessionPanelLoadingSessionId === $sessionId) {
            $this->sessionPanelLoading = false;
            $this->sessionPanelLoadingSessionId = null;
        }

        if ($this->selectedSessionId === $sessionId) {
            $this->prefetchAdjacentSessions($sessionId);
        }
    }

    #[On('session-deleted')]
    public function onSessionDeleted(int $sessionId): void
    {
        if ($this->selectedSessionId === $sessionId) {
            $this->selectedSessionId = null;
            $this->sessionPanelLoading = false;
            $this->sessionPanelLoadingSessionId = null;
        }

        $this->evictCachedSessionPanel($sessionId);
        $this->dispatch('pain-chart-updated');
    }

    #[On('session-updated')]
    public function onSessionUpdated(): void
    {
        $this->dispatch('pain-chart-updated');
    }

    /**
     * @return array{
     *     hasChart: bool,
     *     points: list<array{
     *         label: string,
     *         ordinal: int,
     *         before: int|null,
     *         after: int|null,
     *         progression: string|null,
     *     }>,
     * }
     */
    public function painChartPayload(): array
    {
        $sessions = $this->sessions
            ->sortBy([
                ['session_date', 'asc'],
                ['id', 'asc'],
            ])
            ->values();

        $points = [];

        foreach ($sessions as $session) {
            $before = $session->pain_level_before;
            $after = $session->pain_level_after;

            if ($before === null && $after === null) {
                continue;
            }

            $points[] = [
                'label' => $session->session_date?->format('M j') ?? '—',
                'ordinal' => (int) ($session->getAttribute('case_ordinal') ?? 0),
                'before' => $before !== null ? (int) $before : null,
                'after' => $after !== null ? (int) $after : null,
                'progression' => filled($session->progression_evaluation)
                    ? (string) $session->progression_evaluation
                    : null,
            ];
        }

        return [
            'hasChart' => count($points) >= 2,
            'points' => $points,
        ];
    }

    private function isSessionPanelCached(int $sessionId): bool
    {
        return in_array($sessionId, $this->cachedSessionIds, true);
    }

    private function cacheSessionPanel(int $sessionId): void
    {
        if ($sessionId <= 0) {
            return;
        }

        if ($this->isSessionPanelCached($sessionId)) {
            $this->touchCachedSessionPanel($sessionId);

            return;
        }

        $this->cachedSessionIds[] = $sessionId;
        $this->enforceSessionCacheLimit();
    }

    private function touchCachedSessionPanel(int $sessionId): void
    {
        if (! $this->isSessionPanelCached($sessionId)) {
            return;
        }

        $this->cachedSessionIds = array_values(array_filter(
            $this->cachedSessionIds,
            static fn (int $cachedSessionId): bool => $cachedSessionId !== $sessionId,
        ));
        $this->cachedSessionIds[] = $sessionId;
    }

    private function enforceSessionCacheLimit(): void
    {
        while (count($this->cachedSessionIds) > self::SESSION_CACHE_MAX_PANELS) {
            $evictId = null;

            foreach ($this->cachedSessionIds as $cachedSessionId) {
                if ($cachedSessionId !== $this->selectedSessionId) {
                    $evictId = $cachedSessionId;
                    break;
                }
            }

            if ($evictId === null) {
                break;
            }

            $this->evictCachedSessionPanel($evictId);
        }
    }

    private function evictCachedSessionPanel(int $sessionId): void
    {
        $this->cachedSessionIds = array_values(array_filter(
            $this->cachedSessionIds,
            static fn (int $cachedSessionId): bool => $cachedSessionId !== $sessionId,
        ));
    }

    private function resolveInitialSelectedSession(): void
    {
        $fromQuery = $this->optionalEncryptedSessionIdFromQuery();

        if ($fromQuery !== null) {
            $this->selectSession($fromQuery);
        }
    }

    private function optionalEncryptedSessionIdFromQuery(): ?int
    {
        $raw = request()->query('session_id');

        if (! is_string($raw) || $raw === '') {
            return null;
        }

        try {
            $value = \Illuminate\Support\Facades\Crypt::decryptString($raw);

            if (! ctype_digit($value) || (int) $value <= 0) {
                return null;
            }

            return (int) $value;
        } catch (\Illuminate\Contracts\Encryption\DecryptException) {
            return null;
        }
    }

    /**
     * Computed Patient model — re-fetched on every render and on every
     * method call that reads `$this->patient`. Never held on a public
     * property. Returns null when the patient is gone (concurrent
     * delete); mutating methods call ensurePatient() to abort cleanly
     * in that case.
     */
    public function getPatientProperty(): ?Patient
    {
        if ($this->patientId <= 0) {
            return null;
        }

        return app(IPatientService::class)
            ->findForTherapist($this->patientId, $this->therapistUserId());
    }

    public function getCaseProperty(): ?Injury
    {
        if ($this->caseId <= 0 || $this->patientId <= 0) {
            return null;
        }

        $patient = $this->patient;
        if ($patient === null) {
            return null;
        }

        $case = app(IInjuryService::class)
            ->findForPatient($this->caseId, (int) $patient->user_id);

        if ($case === null) {
            return null;
        }

        $case->load([
            'lifestyles',
            'psychologicalRecords',
            'painPoints',
        ]);

        return $case;
    }

    public function physicalExamAssessmentCompleted(): bool
    {
        return PhysicalExamSystemTemplates::isCompleted($this->assignedTemplates);
    }

    /**
     * @return list<array{label: string, url: string|null}>
     */
    public function getPageBreadcrumbItems(): array
    {
        $patient = $this->patient;
        $case = $this->case;
        if ($patient === null || $case === null) {
            return [
                $this->patientsListBreadcrumbItem(),
                ['label' => 'Case Detail', 'url' => null],
            ];
        }

        return $this->patientCaseDetailPageBreadcrumbItems(
            $patient,
            $case,
            $this->encryptedPatientId,
            $this->encryptedCaseId,
        );
    }

    public function getSessionsProperty(): Collection
    {
        if ($this->caseId <= 0) {
            return new Collection;
        }

        return app(ISessionService::class)->listForCase($this->caseId);
    }

    public function initCaseEditFields(?Injury $case = null): void
    {
        $case ??= $this->case;
        if ($case === null) {
            return;
        }

        $this->caseEdit_diagnose = $case->diagnose;
        $this->caseEdit_injury_type = $case->injury_type;
        $this->caseEdit_cause = $case->cause;
        $this->caseEdit_notes = $case->notes;
        $this->caseEdit_discharge_summary = $case->discharge_summary;
        $this->caseEdit_status = in_array($case->status, ['active', 'on_hold'], true) ? $case->status : 'active';
        $this->caseEdit_severity = filled($case->severity)
            ? strtolower(trim((string) $case->severity))
            : null;
        $this->caseEdit_body_area = $case->body_area;
        $this->fillCaseReferralFieldsFromPatient($this->ensurePatient());
        $this->fillCaseActivitiesFields($case);
    }

    public function openSessionModal(): void
    {
        if (! $this->assertCaseOpenForMutation('Cannot add sessions to a closed case.')) {
            return;
        }

        $this->showSessionModal = true;
        $this->sessionForm_date = now()->format('Y-m-d');
        $this->sessionForm_duration = 45;
        $this->sessionForm_pain_before = 0;
        $this->sessionForm_pain_after = 0;
        $this->sessionForm_progression = null;
        $this->sessionForm_notes = null;
        $this->sessionForm_feedback = null;
    }

    public function closeSessionModal(): void
    {
        $this->showSessionModal = false;
    }

    public function createSession(): void
    {
        if (! $this->assertCaseOpenForMutation('Cannot add sessions to a closed case.')) {
            return;
        }

        $case = $this->ensureCase();

        if ($this->sessionForm_duration === 0) {
            $this->sessionForm_duration = null;
        }

        $rules = array_merge(
            ['sessionForm_date' => SessionFormRules::sessionDateRules($case)],
            SessionFormRules::sharedSessionFieldRules('sessionForm'),
        );

        $this->validate($rules, [
            'sessionForm_date.required' => 'Session date is required.',
            'sessionForm_duration.min' => 'Duration must be at least 1 minute.',
            'sessionForm_duration.max' => 'Duration may not be greater than 480 minutes.',
            'sessionForm_pain_before.min' => 'Pain before must be between 0 and 10.',
            'sessionForm_pain_before.max' => 'Pain before must be between 0 and 10.',
            'sessionForm_pain_after.min' => 'Pain after must be between 0 and 10.',
            'sessionForm_pain_after.max' => 'Pain after must be between 0 and 10.',
            'sessionForm_progression.in' => 'Select a valid progression evaluation.',
        ]);

        $data = new CreateSessionData(
            injuryId: $case->id,
            therapistId: (int) auth()->id(),
            sessionDate: $this->sessionForm_date,
            durationMinutes: $this->sessionForm_duration,
            painLevelBefore: $this->sessionForm_pain_before,
            painLevelAfter: $this->sessionForm_pain_after,
            progressionEvaluation: $this->sessionForm_progression === '' ? null : $this->sessionForm_progression,
            notes: $this->sessionForm_notes === '' ? null : $this->sessionForm_notes,
            feedback: $this->sessionForm_feedback === '' ? null : $this->sessionForm_feedback,
        );

        $session = app(CreateSessionAction::class)->execute($data);

        $this->showSessionModal = false;
        $this->selectSession((int) $session->id);
        $this->dispatch('session-carousel-scroll-to', sessionId: (int) $session->id);
        $this->dispatch('pain-chart-updated');
        $this->notifySuccess('Session added successfully.');
    }

    public function editCaseInfo(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            $this->dispatch('close-edit-case-modal');

            return;
        }

        $this->initCaseEditFields();
        $this->resetErrorBag([
            'caseEdit_diagnose',
            'caseEdit_injury_type',
            'caseEdit_cause',
            'caseEdit_notes',
            'caseEdit_discharge_summary',
            'caseEdit_status',
            'caseEdit_severity',
            'caseEdit_body_area',
        ]);
    }

    public function cancelCaseInfo(): void
    {
        $this->initCaseEditFields();
        $this->resetErrorBag([
            'caseEdit_diagnose',
            'caseEdit_injury_type',
            'caseEdit_cause',
            'caseEdit_notes',
            'caseEdit_discharge_summary',
            'caseEdit_status',
            'caseEdit_severity',
            'caseEdit_body_area',
        ]);
    }

    public function saveCaseInfo(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            $this->dispatch('close-edit-case-modal');

            return;
        }

        $case = $this->ensureCase();

        $this->validate([
            'caseEdit_diagnose' => ['nullable', 'string', 'max:5000'],
            'caseEdit_injury_type' => ['nullable', 'string', 'max:255'],
            'caseEdit_cause' => ['nullable', 'string', 'max:255'],
            'caseEdit_notes' => ['nullable', 'string', 'max:5000'],
            'caseEdit_discharge_summary' => ['nullable', 'string', 'max:5000'],
            'caseEdit_status' => ['required', 'string', Rule::in(['active', 'on_hold'])],
            'caseEdit_severity' => ['nullable', 'string', Rule::in(['mild', 'moderate', 'severe'])],
            'caseEdit_body_area' => ['required', 'string', 'max:100', Rule::in(CaseBodyAreas::values())],
        ]);

        $data = new UpdateCaseData(
            title: $case->title,
            diagnose: $this->caseEdit_diagnose,
            injuryType: $this->caseEdit_injury_type,
            bodyArea: $this->caseEdit_body_area,
            severity: filled($this->caseEdit_severity) ? $this->caseEdit_severity : null,
            cause: $this->caseEdit_cause,
            injuryDate: $case->injury_date?->format('Y-m-d'),
            notes: $this->caseEdit_notes,
            status: $this->caseEdit_status,
            endDate: $case->end_date?->format('Y-m-d'),
            dischargeSummary: $this->caseEdit_discharge_summary,
        );

        app(UpdateCaseAction::class)->execute($case, $data);

        unset($this->case);
        $this->dispatch('close-edit-case-modal');
        $this->notifySuccess('Case info updated.');
    }

    public function openEditCaseNotes(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            $this->dispatch('close-edit-case-notes-modal');

            return;
        }

        $case = $this->ensureCase();
        $this->caseFieldEdit_notes = $case->notes;
        $this->resetErrorBag(['caseFieldEdit_notes']);
    }

    public function resetEditCaseNotes(): void
    {
        $this->caseFieldEdit_notes = null;
        $this->resetErrorBag(['caseFieldEdit_notes']);
    }

    public function saveCaseNotes(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            $this->dispatch('close-edit-case-notes-modal');

            return;
        }

        $case = $this->ensureCase();

        $this->validate([
            'caseFieldEdit_notes' => ['nullable', 'string', 'max:5000'],
        ], [
            'caseFieldEdit_notes.max' => 'Notes cannot exceed 5,000 characters.',
        ]);

        $data = $this->caseUpdateDataPreserving($case, [
            'notes' => $this->blankToNull($this->caseFieldEdit_notes),
        ]);

        app(UpdateCaseAction::class)->execute($case, $data);

        $this->resetEditCaseNotes();
        unset($this->case);
        $this->dispatch('close-edit-case-notes-modal');
        $this->notifySuccess('Notes updated.');
    }

    public function openEditCaseReferral(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            $this->dispatch('close-edit-case-referral-modal');

            return;
        }

        $this->fillCaseReferralFieldsFromPatient($this->ensurePatient());
        $this->resetErrorBag(array_keys(UpdatePhysioPatientProfileRequest::caseDetailReferralRules()));
    }

    public function resetEditCaseReferral(): void
    {
        $this->caseReferralEdit_reffered_by = null;
        $this->caseReferralEdit_referred_date = null;
        $this->caseReferralEdit_note = null;
        $this->caseReferralEdit_pmh = null;
        $this->caseReferralEdit_family_history = null;
        $this->caseReferralEdit_general_health_status = null;
        $this->caseReferralEdit_referral_medication = null;
        $this->caseReferralEdit_diagnosis = null;
        $this->resetErrorBag(array_keys(UpdatePhysioPatientProfileRequest::caseDetailReferralRules()));
    }

    public function saveCaseReferral(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            $this->dispatch('close-edit-case-referral-modal');

            return;
        }

        $patient = $this->ensurePatient();
        $this->authorize('update', $patient);

        $this->validate(
            UpdatePhysioPatientProfileRequest::caseDetailReferralRules(),
            UpdatePhysioPatientProfileRequest::messages(),
        );

        app(UpdatePatientProfileDetailsAction::class)->executeAttributes(
            $patient,
            PatientProfileSectionAttributes::onlyAllowed([
                'reffered_by' => $this->blankToNull($this->caseReferralEdit_reffered_by),
                'referred_date' => $this->blankToNull($this->caseReferralEdit_referred_date),
                'note' => $this->blankToNull($this->caseReferralEdit_note),
                'pmh' => $this->blankToNull($this->caseReferralEdit_pmh),
                'family_history' => $this->blankToNull($this->caseReferralEdit_family_history),
                'general_health_status' => $this->blankToNull($this->caseReferralEdit_general_health_status),
                'referral_medication' => $this->blankToNull($this->caseReferralEdit_referral_medication),
                'diagnosis' => $this->blankToNull($this->caseReferralEdit_diagnosis),
            ]),
        );

        unset($this->patient, $this->case);
        $this->resetErrorBag(array_keys(UpdatePhysioPatientProfileRequest::caseDetailReferralRules()));
        $this->dispatch('close-edit-case-referral-modal');
        $this->notifySuccess('Referral updated.');
    }

    public function openEditCaseActivities(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            $this->dispatch('close-edit-case-activities-modal');

            return;
        }

        $this->fillCaseActivitiesFields($this->ensureCase());
        $this->resetErrorBag(array_keys(UpdatePhysioPatientProfileRequest::caseDetailActivitiesRules()));
    }

    public function resetEditCaseActivities(): void
    {
        $this->caseActivitiesEdit_activities_personal = null;
        $this->caseActivitiesEdit_activities_work = null;
        $this->caseActivitiesEdit_activities_leisure = null;
        $this->caseActivitiesEdit_activities_devices = null;
        $this->resetErrorBag(array_keys(UpdatePhysioPatientProfileRequest::caseDetailActivitiesRules()));
    }

    public function saveCaseActivities(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            $this->dispatch('close-edit-case-activities-modal');

            return;
        }

        $case = $this->ensureCase();

        $this->validate(
            UpdatePhysioPatientProfileRequest::caseDetailActivitiesRules(),
            UpdatePhysioPatientProfileRequest::messages(),
        );

        app(UpdateCaseReferralBackgroundAction::class)->execute(
            $case,
            new UpdateCaseReferralBackgroundData(
                referredByDr: $case->referred_by_dr,
                dateOfReferral: $case->date_of_referral?->format('Y-m-d'),
                chiefComplaint: $case->chief_complaint,
                pastMedicalHistory: $case->past_medical_history,
                generalHealthStatus: $case->general_health_status,
                activitiesPersonal: $this->caseActivitiesEdit_activities_personal,
                activitiesWork: $this->caseActivitiesEdit_activities_work,
                activitiesLeisure: $this->caseActivitiesEdit_activities_leisure,
                activitiesDevices: $this->caseActivitiesEdit_activities_devices,
            ),
            auth()->id() !== null ? (int) auth()->id() : null,
        );

        unset($this->case);
        $this->resetErrorBag(array_keys(UpdatePhysioPatientProfileRequest::caseDetailActivitiesRules()));
        $this->dispatch('close-edit-case-activities-modal');
        $this->notifySuccess('Activities updated.');
    }

    public function openEditCaseDischargeSummary(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            $this->dispatch('close-edit-case-discharge-modal');

            return;
        }

        $case = $this->ensureCase();
        $this->caseFieldEdit_discharge_summary = $case->discharge_summary;
        $this->resetErrorBag(['caseFieldEdit_discharge_summary']);
    }

    public function resetEditCaseDischargeSummary(): void
    {
        $this->caseFieldEdit_discharge_summary = null;
        $this->resetErrorBag(['caseFieldEdit_discharge_summary']);
    }

    public function saveCaseDischargeSummary(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            $this->dispatch('close-edit-case-discharge-modal');

            return;
        }

        $case = $this->ensureCase();

        $this->validate([
            'caseFieldEdit_discharge_summary' => ['nullable', 'string', 'max:5000'],
        ], [
            'caseFieldEdit_discharge_summary.max' => 'Discharge summary cannot exceed 5,000 characters.',
        ]);

        $data = $this->caseUpdateDataPreserving($case, [
            'dischargeSummary' => $this->blankToNull($this->caseFieldEdit_discharge_summary),
        ]);

        app(UpdateCaseAction::class)->execute($case, $data);

        $this->resetEditCaseDischargeSummary();
        unset($this->case);
        $this->dispatch('close-edit-case-discharge-modal');
        $this->notifySuccess('Discharge summary updated.');
    }

    /**
     * @param  array{notes?: ?string, dischargeSummary?: ?string}  $overrides
     */
    private function caseUpdateDataPreserving(Injury $case, array $overrides = []): UpdateCaseData
    {
        return new UpdateCaseData(
            title: $case->title,
            diagnose: $case->diagnose,
            injuryType: $case->injury_type,
            bodyArea: $case->body_area,
            severity: $case->severity,
            cause: $case->cause,
            injuryDate: $case->injury_date?->format('Y-m-d'),
            notes: array_key_exists('notes', $overrides) ? $overrides['notes'] : $case->notes,
            status: $case->status,
            endDate: $case->end_date?->format('Y-m-d'),
            dischargeSummary: array_key_exists('dischargeSummary', $overrides)
                ? $overrides['dischargeSummary']
                : $case->discharge_summary,
        );
    }

    private function blankToNull(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    public function combinedReferralDisplay(): string
    {
        $patient = $this->patient;
        if ($patient === null) {
            return 'No referral details';
        }

        $referral = collect([
            filled($patient->reffered_by) ? 'Referred by Dr.: '.$patient->reffered_by : null,
            filled($patient->referred_date) ? 'Date of referral: '.$patient->referred_date?->format('M d, Y') : null,
        ])->filter()->implode("\n");

        $reason = collect([
            filled($patient->note) ? "Chief Complaint:\n".$patient->note : null,
            filled($patient->pmh) ? "Past Medical History:\n".$patient->pmh : null,
            filled($patient->family_history) ? "Family History:\n".$patient->family_history : null,
            filled($patient->general_health_status) ? "General Health Status:\n".$patient->general_health_status : null,
            filled($patient->referral_medication) ? "Medication:\n".$patient->referral_medication : null,
            filled($patient->diagnosis) ? "Referral Diagnosis:\n".$patient->diagnosis : null,
        ])->filter()->implode("\n\n");

        $combined = collect([$referral, $reason])
            ->filter(static fn (string $block): bool => $block !== '')
            ->implode("\n\n");

        return $combined !== '' ? $combined : 'No referral details';
    }

    /**
     * @return array<int, array{label: string, value: string}>
     */
    public function referralSourceFields(): array
    {
        $patient = $this->patient;
        if ($patient === null) {
            return [];
        }

        return $this->filledDisplayFields([
            ['label' => 'Referred by Dr.', 'value' => $patient->reffered_by],
            ['label' => 'Date of referral', 'value' => $patient->referred_date?->format('M d, Y')],
        ]);
    }

    /**
     * @return array<int, array{label: string, value: string}>
     */
    public function clinicalBackgroundFields(): array
    {
        $patient = $this->patient;
        if ($patient === null) {
            return [];
        }

        return $this->filledDisplayFields([
            ['label' => 'Chief Complaint', 'value' => $patient->note],
            ['label' => 'Past Medical History', 'value' => $patient->pmh],
            ['label' => 'Family History', 'value' => $patient->family_history],
            ['label' => 'General Health Status', 'value' => $patient->general_health_status],
            ['label' => 'Medication', 'value' => $patient->referral_medication],
            ['label' => 'Referral Diagnosis', 'value' => $patient->diagnosis],
        ]);
    }

    /**
     * @param  list<array{label: string, value: mixed}>  $fields
     * @return array<int, array{label: string, value: string}>
     */
    private function filledDisplayFields(array $fields): array
    {
        return collect($fields)
            ->filter(static fn (array $field): bool => filled($field['value']))
            ->map(static fn (array $field): array => [
                'label' => $field['label'],
                'value' => (string) $field['value'],
            ])
            ->values()
            ->all();
    }

    private function fillCaseReferralFieldsFromPatient(Patient $patient): void
    {
        $this->caseReferralEdit_reffered_by = $patient->reffered_by;
        $this->caseReferralEdit_referred_date = $patient->referred_date?->format('Y-m-d');
        $this->caseReferralEdit_note = $patient->note;
        $this->caseReferralEdit_pmh = $patient->pmh;
        $this->caseReferralEdit_family_history = $patient->family_history;
        $this->caseReferralEdit_general_health_status = $patient->general_health_status;
        $this->caseReferralEdit_referral_medication = $patient->referral_medication;
        $this->caseReferralEdit_diagnosis = $patient->diagnosis;
    }

    private function fillCaseActivitiesFields(Injury $case): void
    {
        $this->caseActivitiesEdit_activities_personal = $case->activities_personal;
        $this->caseActivitiesEdit_activities_work = $case->activities_work;
        $this->caseActivitiesEdit_activities_leisure = $case->activities_leisure;
        $this->caseActivitiesEdit_activities_devices = $case->activities_devices;
    }

    public function openCloseCaseModal(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            return;
        }

        $this->closeCaseForm_end_date = now()->format('Y-m-d');
        $this->resetErrorBag(['closeCaseForm_end_date']);
    }

    public function resetCloseCaseForm(): void
    {
        $this->closeCaseForm_end_date = '';
        $this->resetErrorBag(['closeCaseForm_end_date']);
    }

    public function closeCase(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            return;
        }

        $case = $this->ensureCase();

        $endDateRules = ['required', 'date'];
        if ($case->injury_date !== null) {
            $endDateRules[] = 'after_or_equal:'.$case->injury_date->format('Y-m-d');
        }

        $this->validate([
            'closeCaseForm_end_date' => $endDateRules,
        ], [
            'closeCaseForm_end_date.required' => 'End date is required when closing a case.',
            'closeCaseForm_end_date.after_or_equal' => 'End date cannot be before the case start date.',
        ]);

        $data = new UpdateCaseData(
            title: $case->title,
            diagnose: $case->diagnose,
            injuryType: $case->injury_type,
            bodyArea: $case->body_area,
            severity: $case->severity,
            cause: $case->cause,
            injuryDate: $case->injury_date?->format('Y-m-d'),
            notes: $case->notes,
            status: 'closed',
            endDate: $this->closeCaseForm_end_date,
            dischargeSummary: $case->discharge_summary,
        );

        app(UpdateCaseAction::class)->execute($case, $data);

        $this->resetCloseCaseForm();
        $this->dispatch('close-close-case-modal');
        $this->notifySuccess('Case closed.');
    }

    public function openDeleteCaseModal(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            return;
        }

        $this->deleteConfirmText = '';
        $this->showDeleteCaseModal = true;
    }

    public function closeDeleteCaseModal(): void
    {
        $this->deleteConfirmText = '';
        $this->showDeleteCaseModal = false;
    }

    public function deleteCase(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            return;
        }

        if ($this->deleteConfirmText !== 'DELETE') {
            return;
        }

        $case = $this->ensureCase();
        $patient = $this->ensurePatient();

        $this->authorizePatientOwnership($this->patientId);
        $this->authorizeCaseBelongsToPatient($case->id, (int) $patient->user_id);

        app(DeleteCaseAction::class)->execute($case->id);

        session()->flash('success', 'Case deleted successfully.');

        $this->redirect(
            PatientProfile::getUrl(['patient_id' => $this->encryptedPatientId], panel: 'physio').'#section-cases'
        );
    }

    public function reopenCase(): void
    {
        $case = $this->ensureCase();

        $data = new UpdateCaseData(
            title: $case->title,
            diagnose: $case->diagnose,
            injuryType: $case->injury_type,
            bodyArea: $case->body_area,
            severity: $case->severity,
            cause: $case->cause,
            injuryDate: $case->injury_date?->format('Y-m-d'),
            notes: $case->notes,
            status: 'active',
            endDate: null,
            dischargeSummary: $case->discharge_summary,
        );

        app(UpdateCaseAction::class)->execute($case, $data);

        $this->notifySuccess('Case reopened.');
    }

    public function openPainMapModal(): void
    {
        $case = $this->case;
        if ($case === null) {
            return;
        }

        $this->painMapPoints = $case->painPoints
            ->map(static fn ($point): array => [
                'x' => (float) $point->x,
                'y' => (float) $point->y,
                'severity' => $point->severity,
            ])
            ->all();

        $this->showPainMapModal = true;

        $this->dispatch('pain-map-opened');
    }

    public function closePainMapModal(): void
    {
        $this->showPainMapModal = false;
    }

    /**
     * Called directly from the `@script` click handler on the editor canvas
     * (see pain-map-modal partial) — not through a form submit, so the
     * closed-case guard has to be re-checked here rather than relying on
     * a disabled-button state alone.
     */
    public function addPoint(float $x, float $y, string $severity): void
    {
        if (! $this->assertCaseOpenForMutation('Cannot modify the pain map on a closed case.')) {
            return;
        }

        $this->painMapPoints[] = [
            'x' => $x,
            'y' => $y,
            'severity' => $severity,
        ];
    }

    public function clearPainMapPoints(): void
    {
        if (! $this->assertCaseOpenForMutation('Cannot modify the pain map on a closed case.')) {
            return;
        }

        $this->painMapPoints = [];

        $this->dispatch('pain-map-cleared');
    }

    public function undoLastPoint(): void
    {
        if (! $this->assertCaseOpenForMutation('Cannot modify the pain map on a closed case.')) {
            return;
        }

        if ($this->painMapPoints === []) {
            return;
        }

        array_pop($this->painMapPoints);

        $this->dispatch('pain-map-undo');
    }

    public function savePainMap(): void
    {
        if (! $this->assertCaseOpenForMutation('Cannot modify the pain map on a closed case.')) {
            return;
        }

        $case = $this->ensureCase();
        $patient = $this->ensurePatient();

        try {
            app(SavePainMapAction::class)->execute(new SavePainMapData(
                injuryId: $case->id,
                therapistUserId: (int) auth()->id(),
                patientUserId: (int) $patient->user_id,
                points: $this->painMapPoints,
            ));
        } catch (PainMapCannotBeSavedException $e) {
            $this->notifyError($e->getMessage());

            return;
        }

        $this->showPainMapModal = false;

        // Bust the computed-property cache (see uploadCaseDocument()) so
        // the thumbnail re-renders with the saved point set.
        unset($this->case);

        $this->notifySuccess('Pain map saved.');
    }

    /**
     * Mutating-method guards. Re-fetch the live model via the computed
     * properties and abort cleanly when the row is gone (concurrent
     * delete). Use these in every method that persists changes —
     * never trust the wire payload to still resolve to the live row.
     */
    private function ensurePatient(): Patient
    {
        $patient = $this->patient;
        if ($patient === null) {
            abort(404);
        }

        return $patient;
    }

    private function ensureCase(): Injury
    {
        $case = $this->case;
        if ($case === null) {
            abort(404);
        }

        return $case;
    }
}
