<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Pages;

use App\Core\Support\EncryptedId;
use App\Core\Support\Traits\AuthorizesPhysioPatientAccess;
use App\Core\Support\Traits\DecryptsRouteIds;
use App\Domains\Injuries\Actions\DeleteCaseAction;
use App\Domains\Injuries\Actions\DeleteInjuryDocumentAction;
use App\Domains\Injuries\Actions\SavePainMapAction;
use App\Domains\Injuries\Actions\UpdateCaseAction;
use App\Domains\Injuries\Actions\UploadInjuryDocumentFileAction;
use App\Domains\Injuries\Exceptions\InjuryDocumentFileNotFoundException;
use App\Domains\Injuries\Exceptions\PainMapCannotBeSavedException;
use App\Domains\Storage\Exceptions\StorageQuotaExceededException;
use App\Domains\Storage\Exceptions\UploadRateLimitException;
use App\Domains\Injuries\DTO\SavePainMapData;
use App\Domains\Injuries\DTO\UpdateCaseData;
use App\Domains\Injuries\DTO\UploadInjuryDocumentFileData;
use App\Domains\Injuries\Interface\Services\IInjuryDocumentService;
use App\Domains\Injuries\Interface\Services\IInjuryService;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Models\InjuryDocument;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Actions\CreateSessionAction;
use App\Domains\Sessions\DTO\CreateSessionData;
use App\Domains\Sessions\Interface\Services\ISessionService;
use App\Domains\Sessions\Requests\SessionFormRules;
use App\Domains\Templates\Enums\TemplateLevel;
use App\Domains\Templates\Interface\Services\IFormEntryService;
use App\Filament\Concerns\NotifiesWithFilament;
use App\Filament\Physio\Patients\Concerns\GuardsClosedPhysioCase;
use App\Filament\Physio\Patients\Concerns\ManagesAssignedTemplates;
use App\Filament\Physio\Patients\Concerns\RecordsSessionPayment;
use App\Filament\Physio\Concerns\BuildsPhysioPatientBreadcrumbs;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class PatientCaseDetail extends Page
{
    use AuthorizesPhysioPatientAccess;
    use BuildsPhysioPatientBreadcrumbs;
    use DecryptsRouteIds;
    use GuardsClosedPhysioCase;
    use ManagesAssignedTemplates;
    use NotifiesWithFilament;
    use RecordsSessionPayment;
    use WithFileUploads;

    public string $encryptedPatientId = '';

    public string $encryptedCaseId = '';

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

    public bool $showSessionModal = false;

    public string $sessionForm_date = '';

    public ?int $sessionForm_duration = null;

    public ?int $sessionForm_pain_before = null;

    public ?int $sessionForm_pain_after = null;

    public ?string $sessionForm_progression = null;

    public ?string $sessionForm_notes = null;

    public bool $sessionForm_paymentEnabled = false;

    public ?float $sessionForm_paymentAmount = null;

    public ?string $sessionForm_paymentDate = null;

    public bool $editingCaseInfo = false;

    public ?string $caseEdit_diagnose = null;

    public ?string $caseEdit_injury_type = null;

    public ?string $caseEdit_cause = null;

    public ?string $caseEdit_notes = null;

    public ?string $caseEdit_discharge_summary = null;

    public string $closeCaseForm_end_date = '';

    public bool $showDocumentUpload = false;

    public mixed $caseUploadFile = null;

    public ?string $caseUploadCategory = null;

    /**
     * #[Locked] — security identifier. Set only via
     * confirmDeleteDocument(int $id) which validates the document
     * belongs to this case before storing the id. The locked
     * attribute is the defence-in-depth that stops the wire payload
     * from being rewritten between the confirm click and the
     * subsequent deleteCaseDocument() call.
     */
    #[Locked]
    public ?int $deletingDocumentId = null;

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

        $this->initCaseEditFields($case);
        $this->initializeAssignedTemplateSupport();
    }

    protected function templateAssignmentLevel(): TemplateLevel
    {
        return TemplateLevel::Case;
    }

    protected function templateAssignmentTargetId(): int
    {
        return $this->caseId;
    }

    protected function assignedTemplatesList(): \Illuminate\Database\Eloquent\Collection
    {
        if ($this->caseId <= 0) {
            return new \Illuminate\Database\Eloquent\Collection;
        }

        return app(IFormEntryService::class)->listForCase($this->caseId);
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
            'documents',
            'lifestyles',
            'psychologicalRecords',
            'painPoints',
        ]);

        return $case;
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
    }

    public function openSessionModal(): void
    {
        if (! $this->assertCaseOpenForMutation('Cannot add sessions to a closed case.')) {
            return;
        }

        $this->showSessionModal = true;
        $this->sessionForm_date = now()->format('Y-m-d');
        $this->sessionForm_duration = null;
        $this->sessionForm_pain_before = null;
        $this->sessionForm_pain_after = null;
        $this->sessionForm_progression = null;
        $this->sessionForm_notes = null;
        $this->sessionForm_paymentEnabled = false;
        $this->sessionForm_paymentAmount = null;
        $this->sessionForm_paymentDate = null;
    }

    public function closeSessionModal(): void
    {
        $this->showSessionModal = false;
    }

    public function updatedSessionForm_paymentEnabled(mixed $value): void
    {
        if (filter_var($value, FILTER_VALIDATE_BOOLEAN)) {
            $this->sessionForm_paymentDate = $this->sessionForm_date;
        }
    }

    public function createSession(): void
    {
        if (! $this->assertCaseOpenForMutation('Cannot add sessions to a closed case.')) {
            return;
        }

        $case = $this->ensureCase();
        $patient = $this->ensurePatient();

        if ($this->sessionForm_duration === 0) {
            $this->sessionForm_duration = null;
        }

        $rules = array_merge(
            ['sessionForm_date' => SessionFormRules::sessionDateRules($case)],
            SessionFormRules::sharedSessionFieldRules('sessionForm'),
        );

        if ($this->sessionForm_paymentEnabled) {
            $rules['sessionForm_paymentAmount'] = ['required', 'numeric', 'min:0.01'];
            $rules['sessionForm_paymentDate'] = ['required', 'date'];
        }

        $this->validate($rules, [
            'sessionForm_paymentAmount.required' => 'Amount is required when recording a payment.',
            'sessionForm_paymentAmount.min' => 'Amount must be greater than zero.',
            'sessionForm_paymentDate.required' => 'Payment date is required when recording a payment.',
        ]);

        $storageAmount = null;
        if ($this->sessionForm_paymentEnabled) {
            try {
                $storageAmount = $this->resolvePaymentStorageAmount($this->sessionForm_paymentAmount);
            } catch (\Illuminate\Validation\ValidationException $e) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'sessionForm_paymentAmount' => $e->errors()['amount'] ?? ['Amount must be greater than zero.'],
                ]);
            }
        }

        $data = new CreateSessionData(
            injuryId: $case->id,
            therapistId: (int) auth()->id(),
            sessionDate: $this->sessionForm_date,
            durationMinutes: $this->sessionForm_duration,
            painLevelBefore: $this->sessionForm_pain_before,
            painLevelAfter: $this->sessionForm_pain_after,
            progressionEvaluation: $this->sessionForm_progression === '' ? null : $this->sessionForm_progression,
            notes: $this->sessionForm_notes === '' ? null : $this->sessionForm_notes,
        );

        app(CreateSessionAction::class)->execute($data);

        $paymentRecorded = false;
        if ($this->sessionForm_paymentEnabled && $storageAmount !== null) {
            $paymentRecorded = $this->recordSessionPayment(
                patientName: $patient->fullName(),
                sessionDate: $this->sessionForm_date,
                storageAmount: $storageAmount,
                transactionDate: (string) $this->sessionForm_paymentDate,
                failureTitle: 'Session saved, but payment could not be recorded',
            );
        }

        $this->showSessionModal = false;

        if ($this->sessionForm_paymentEnabled && $paymentRecorded) {
            $this->notifySuccess('Session and payment saved successfully.');
        } elseif (! $this->sessionForm_paymentEnabled) {
            $this->notifySuccess('Session added successfully.');
        }
        // Payment failure already toasted; session remains saved.
    }

    public function editCaseInfo(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            return;
        }

        $this->editingCaseInfo = true;
        $this->dispatch('scroll-to-case-info');
    }

    public function cancelCaseInfo(): void
    {
        $this->editingCaseInfo = false;
        $this->initCaseEditFields();
    }

    public function saveCaseInfo(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            return;
        }

        $case = $this->ensureCase();

        $this->validate([
            'caseEdit_diagnose' => ['nullable', 'string', 'max:5000'],
            'caseEdit_injury_type' => ['nullable', 'string', 'max:255'],
            'caseEdit_cause' => ['nullable', 'string', 'max:255'],
            'caseEdit_notes' => ['nullable', 'string', 'max:5000'],
            'caseEdit_discharge_summary' => ['nullable', 'string', 'max:5000'],
        ]);

        $data = new UpdateCaseData(
            title: $case->title,
            diagnose: $this->caseEdit_diagnose,
            injuryType: $this->caseEdit_injury_type,
            bodyArea: $case->body_area,
            severity: $case->severity,
            cause: $this->caseEdit_cause,
            injuryDate: $case->injury_date?->format('Y-m-d'),
            notes: $this->caseEdit_notes,
            status: $case->status,
            endDate: $case->end_date?->format('Y-m-d'),
            dischargeSummary: $this->caseEdit_discharge_summary,
        );

        app(UpdateCaseAction::class)->execute($case, $data);

        $this->editingCaseInfo = false;
        $this->notifySuccess('Case info updated.');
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

    public function openDocumentUpload(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            return;
        }

        $this->showDocumentUpload = true;
        $this->caseUploadFile = null;
        $this->caseUploadCategory = null;
    }

    public function cancelDocumentUpload(): void
    {
        $this->showDocumentUpload = false;
        $this->caseUploadFile = null;
        $this->caseUploadCategory = null;
    }

    public function uploadCaseDocument(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            return;
        }

        $case = $this->ensureCase();

        $this->validate([
            'caseUploadFile' => [
                'required',
                'file',
                'mimes:pdf,jpg,jpeg,png',
                'max:25600',
            ],
            'caseUploadCategory' => ['nullable', 'string', 'max:100'],
        ]);

        $file = $this->caseUploadFile;
        if (! $file instanceof TemporaryUploadedFile) {
            $this->addError('caseUploadFile', 'Please wait for the file to finish processing, then try again.');

            return;
        }

        // File I/O delegated to UploadInjuryDocumentFileAction. Page
        // never touches Storage:: directly — that would be
        // infrastructure leaking into the presentation layer.
        try {
            app(UploadInjuryDocumentFileAction::class)->execute(
                new UploadInjuryDocumentFileData(
                    injuryId: $case->id,
                    uploadedBy: (int) auth()->id(),
                    file: $file,
                    category: $this->caseUploadCategory ?: null,
                ),
            );
        } catch (StorageQuotaExceededException $e) {
            $this->notifyError($e->getMessage());

            return;
        } catch (UploadRateLimitException $e) {
            $this->notifyError($e->getMessage());

            return;
        } catch (\InvalidArgumentException $e) {
            $this->addError('caseUploadFile', $e->getMessage());

            return;
        }

        $this->showDocumentUpload = false;
        $this->caseUploadFile = null;
        $this->caseUploadCategory = null;

        // Livewire 3 caches computed properties for the duration of a
        // single request. ensureCase() above already resolved $this->case,
        // so the post-render read in the blade would otherwise reuse the
        // stale instance (without the document we just inserted). unset()
        // busts the cache so the next access to $this->case re-runs
        // getCaseProperty() and re-loads the documents relation.
        unset($this->case);

        $this->notifySuccess('Document uploaded successfully.');
    }

    public function downloadCaseDocument(string $encryptedDocId): mixed
    {
        $docId = EncryptedId::decode($encryptedDocId);
        $document = InjuryDocument::query()
            ->with(['injury.patient'])
            ->findOrFail($docId);

        $patient = $document->injury?->patient;
        abort_unless(
            $patient !== null
                && (int) $patient->therapist_id === (int) auth()->id(),
            403,
        );

        abort_unless((int) $document->injury_id === $this->caseId, 403);

        try {
            $url = app(IInjuryDocumentService::class)->temporaryDownloadUrl($docId);

            return redirect()->away($url);
        } catch (InjuryDocumentFileNotFoundException) {
            $this->notifyError('File not found.');

            return null;
        }
    }

    /**
     * Belongs-to-case guard for the inline delete-confirm row. The
     * #[Locked] attribute on $deletingDocumentId is the defence in
     * depth — but the guard here is the authoritative check that the
     * document the therapist clicked actually belongs to the case
     * they are currently viewing.
     */
    public function confirmDeleteDocument(int $id): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            return;
        }

        $document = app(IInjuryDocumentService::class)->findById($id);
        abort_unless(
            $document instanceof InjuryDocument
                && (int) $document->injury_id === $this->caseId,
            403
        );

        $this->deletingDocumentId = $id;
    }

    public function cancelDeleteDocument(): void
    {
        $this->deletingDocumentId = null;
    }

    public function deleteCaseDocument(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            return;
        }

        if ($this->deletingDocumentId === null) {
            return;
        }

        $document = app(IInjuryDocumentService::class)
            ->findById((int) $this->deletingDocumentId);

        if (! $document instanceof InjuryDocument) {
            $this->deletingDocumentId = null;

            return;
        }

        // Re-run the ownership check — defence-in-depth in case the
        // case id changed between the confirm and this click.
        abort_unless(
            (int) $document->injury_id === $this->caseId,
            403
        );

        // File I/O delegated to DeleteInjuryDocumentAction. The action
        // is responsible for both the DB row and the underlying R2 file.
        $patient = $this->ensurePatient();

        app(DeleteInjuryDocumentAction::class)->execute(
            documentId: (int) $this->deletingDocumentId,
            therapistProfileId: (int) (auth()->user()?->therapistProfile?->id ?? 0),
        );

        $this->deletingDocumentId = null;

        // Bust the computed-property cache (see uploadCaseDocument()) so
        // the documents table re-renders without the deleted row.
        unset($this->case);

        $this->notifySuccess('Document deleted.');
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
