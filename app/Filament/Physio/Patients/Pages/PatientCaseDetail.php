<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Pages;

use App\Core\AgenticAi\Repositories\CaseAgentBriefUsageRepository;
use App\Core\Support\EncryptedId;
use App\Core\Support\Traits\AuthorizesPhysioPatientAccess;
use App\Core\Support\Traits\DecryptsRouteIds;
use App\Domains\Injuries\Actions\DeleteCaseAction;
use App\Domains\Injuries\Actions\SavePainMapAction;
use App\Domains\Injuries\DTO\SavePainMapData;
use App\Domains\Injuries\Exceptions\PainMapCannotBeSavedException;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Services\InjuryService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\PatientService;
use App\Domains\Sessions\DTO\CreateSessionData;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Sessions\Requests\SessionFormRules;
use App\Domains\Sessions\Services\PainProgressionService;
use App\Domains\Sessions\Services\SessionService;
use App\Domains\Templates\Services\FormEntryService;
use App\Domains\Templates\Support\PhysicalExamSystemTemplates;
use App\Filament\Concerns\NotifiesWithFilament;
use App\Filament\Physio\Concerns\BuildsPhysioPatientBreadcrumbs;
use App\Filament\Physio\Patients\Concerns\GuardsClosedPhysioCase;
use App\Filament\Physio\Patients\Concerns\ManagesAssignedTemplates;
use App\Filament\Physio\Patients\Concerns\ManagesCaseDocuments;
use App\Filament\Physio\Patients\Concerns\ManagesTemplateFillModal;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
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
    use ManagesTemplateFillModal;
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

    private const SESSION_PREFETCH_RADIUS = 0;

    /** Max mounted session panels per case page visit (LRU eviction beyond this). */
    private const SESSION_CACHE_MAX_PANELS = 1;

    public bool $showSessionModal = false;

    /** B1: mount PatientCaseFieldModals only after first modal open. */
    public bool $caseFieldModalsMounted = false;

    /** B1: mount CaseAgentBriefSheet only after first Case brief open. */
    public bool $caseAgentBriefMounted = false;

    /** B1: mount pain-map artwork/markers inside the always-on Pattern A shell. */
    public bool $painMapBodyMounted = false;

    public string $sessionForm_date = '';

    public ?int $sessionForm_duration = null;

    public ?int $sessionForm_pain_before = null;

    public ?int $sessionForm_pain_after = null;

    public ?string $sessionForm_progression = null;

    public ?string $sessionForm_notes = null;

    public ?string $sessionForm_feedback = null;

    public bool $showPainMapModal = false;

    /**
     * @var array<int, array{view: string, x: float, y: float, severity: string}>
     */
    public array $painMapPoints = [];

    public bool $showDeleteCaseModal = false;

    public string $deleteConfirmText = '';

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

        $patient = app(PatientService::class)
            ->findForTherapist($patientId, $this->therapistUserId());

        if (! $patient) {
            abort(404);
        }

        $this->authorizeCaseBelongsToPatient($caseId, (int) $patient->user_id);

        $case = app(InjuryService::class)
            ->findForPatient($caseId, $patient->user_id);

        if (! $case) {
            abort(404);
        }

        $this->patientId = (int) $patient->id;
        $this->caseId = (int) $case->id;
        $this->canUseCaseBrief = app(CaseAgentBriefUsageRepository::class)
            ->isEnabled($this->therapistUserId());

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

        return app(FormEntryService::class)->listForCase($this->caseId);
    }

    public function ensureCaseFieldModalsMounted(): void
    {
        $this->caseFieldModalsMounted = true;
    }

    public function ensureCaseAgentBriefMounted(): void
    {
        if (! $this->canUseCaseBrief) {
            return;
        }

        $this->caseAgentBriefMounted = true;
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

        $session = app(SessionService::class)->findById($sessionId);

        if ($session === null || (int) $session->injury_id !== $this->caseId) {
            return;
        }

        $wasCached = $this->isSessionPanelCached($sessionId);

        // Panels are not in the DOM while selectedSessionId is null, so a
        // cached id still needs a fresh nested mount after deselect.
        $needsFreshMount = $this->selectedSessionId === null || ! $wasCached;
        $this->sessionPanelLoading = $needsFreshMount;
        $this->sessionPanelLoadingSessionId = $needsFreshMount ? $sessionId : null;
        $this->selectedSessionId = (int) $session->id;
        // Cache after selection so LRU eviction keeps the newly selected panel.
        $this->cacheSessionPanel($sessionId);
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
        return app(PainProgressionService::class)->buildChartPayload($this->sessions);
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

        return app(PatientService::class)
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

        $case = app(InjuryService::class)
            ->findForPatient($this->caseId, (int) $patient->user_id);

        if ($case === null) {
            return null;
        }

        $case->loadMissing([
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

        return app(SessionService::class)->listForCase($this->caseId);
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
        $this->authorize('update', $case);
        $this->authorize('create', WorkoutSession::class);

        if ($this->sessionForm_duration === 0) {
            $this->sessionForm_duration = null;
        }

        $rules = array_merge(
            ['sessionForm_date' => SessionFormRules::sessionDateRules($case)],
            SessionFormRules::sharedSessionFieldRules('sessionForm'),
        );

        $this->validate($rules, SessionFormRules::sharedSessionFieldMessages('sessionForm'));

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

        $session = app(SessionService::class)->createForCase($data);

        $this->showSessionModal = false;
        $this->selectSession((int) $session->id);
        $this->dispatch('session-carousel-scroll-to', sessionId: (int) $session->id);
        $this->dispatch('pain-chart-updated');
        $this->notifySuccess('Session added successfully.');
    }

    #[On('case-updated')]
    public function refreshCaseSummaryFromChild(): void
    {
        unset($this->case, $this->patient);
    }

    public function openPainMapModal(): void
    {
        if ($this->showPainMapModal) {
            return;
        }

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

        $this->painMapBodyMounted = true;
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
        $this->authorize('update', $case);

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
        $this->authorize('delete', $case);

        app(DeleteCaseAction::class)->execute($case->id);

        session()->flash('success', 'Case deleted successfully.');

        $this->redirect(
            PatientProfile::getUrl(['patient_id' => $this->encryptedPatientId], panel: 'physio').'#section-cases'
        );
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
    protected function filledDisplayFields(array $fields): array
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

    protected function ensurePatient(): Patient
    {
        $patient = $this->patient;
        if ($patient === null) {
            abort(404);
        }

        return $patient;
    }

    protected function ensureCase(): Injury
    {
        $case = $this->case;
        if ($case === null) {
            abort(404);
        }

        return $case;
    }
}
