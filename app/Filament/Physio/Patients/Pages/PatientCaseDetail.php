<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Pages;

use App\Domains\Injuries\Actions\CloseCaseAction;
use App\Domains\Injuries\Actions\DeleteCaseAction;
use App\Domains\Injuries\Actions\DeleteInjuryDocumentAction;
use App\Domains\Injuries\Actions\UpdateCaseAction;
use App\Domains\Injuries\Actions\UploadInjuryDocumentAction;
use App\Domains\Injuries\DTO\UpdateCaseData;
use App\Domains\Injuries\DTO\UploadInjuryDocumentData;
use App\Domains\Injuries\Interface\Services\IInjuryDocumentService;
use App\Domains\Injuries\Interface\Services\IInjuryService;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Models\InjuryDocument;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Actions\CreateSessionAction;
use App\Domains\Sessions\DTO\CreateSessionData;
use App\Domains\Sessions\Interface\Services\ISessionService;
use App\Domains\Templates\DTO\CreateFormEntryData;
use App\Domains\Templates\Interface\Services\IFormEntryService;
use App\Core\Support\EncryptedId;
use App\Core\Support\Traits\AuthorizesPhysioPatientAccess;
use App\Core\Support\Traits\DecryptsRouteIds;
use App\Filament\Physio\Patients\Concerns\ManagesTemplateAssessments;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class PatientCaseDetail extends Page
{
    use AuthorizesPhysioPatientAccess;
    use DecryptsRouteIds;
    use ManagesTemplateAssessments;
    use WithFileUploads;

    public string $encryptedPatientId = '';

    public string $encryptedCaseId = '';

    public Patient $patient;

    public Injury $case;

    public Collection $sessions;

    public bool $showSessionModal = false;

    public string $sessionForm_date = '';

    public ?int $sessionForm_duration = null;

    public ?int $sessionForm_pain_before = null;

    public ?int $sessionForm_pain_after = null;

    public ?string $sessionForm_progression = null;

    public ?string $sessionForm_notes = null;

    public bool $editingCaseInfo = false;

    public ?string $caseEdit_diagnose = null;

    public ?string $caseEdit_injury_type = null;

    public ?string $caseEdit_cause = null;

    public ?string $caseEdit_notes = null;

    public bool $showCloseConfirm = false;

    public bool $showDocumentUpload = false;

    public mixed $caseUploadFile = null;

    public ?string $caseUploadCategory = null;

    public ?int $deletingDocumentId = null;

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

        $this->encryptedPatientId = EncryptedId::encode($patientId);
        $this->encryptedCaseId = EncryptedId::encode($caseId);

        $this->authorizePatientOwnership($patientId);

        $patient = app(IPatientService::class)
            ->findForTherapist($patientId, $this->therapistUserId());

        if (! $patient) {
            abort(404);
        }

        $this->patient = $patient;

        $this->authorizeCaseBelongsToPatient($caseId, (int) $this->patient->user_id);

        $case = app(IInjuryService::class)
            ->findForPatient($caseId, $this->patient->user_id);

        if (! $case) {
            abort(404);
        }

        $this->case = $case;

        $this->case->load([
            'documents',
            'physicalAssessments',
            'lifestyles',
            'psychologicalRecords',
        ]);

        $this->loadSessions();
        $this->initCaseEditFields();
        $this->initializeAssessments();
    }

    protected function assessmentLevel(): string
    {
        return 'case';
    }

    protected function fetchAssessments(): EloquentCollection
    {
        return app(IFormEntryService::class)->listForCase($this->case->id);
    }

    protected function buildFormEntryData(): CreateFormEntryData
    {
        return new CreateFormEntryData(
            templateId: (int) $this->selectedTemplateId,
            therapistId: (int) auth()->id(),
            patientUserId: (int) $this->patient->user_id,
            injuryId: $this->case->id,
            sessionId: null,
            answers: $this->formAnswers,
        );
    }

    public function loadSessions(): void
    {
        $this->sessions = app(ISessionService::class)
            ->listForCase($this->case->id);
    }

    public function initCaseEditFields(): void
    {
        $this->caseEdit_diagnose = $this->case->diagnose;
        $this->caseEdit_injury_type = $this->case->injury_type;
        $this->caseEdit_cause = $this->case->cause;
        $this->caseEdit_notes = $this->case->notes;
    }

    public function openSessionModal(): void
    {
        $this->showSessionModal = true;
        $this->sessionForm_date = now()->format('Y-m-d');
        $this->sessionForm_duration = null;
        $this->sessionForm_pain_before = null;
        $this->sessionForm_pain_after = null;
        $this->sessionForm_progression = null;
        $this->sessionForm_notes = null;
    }

    public function closeSessionModal(): void
    {
        $this->showSessionModal = false;
    }

    public function createSession(): void
    {
        if ($this->sessionForm_duration === 0) {
            $this->sessionForm_duration = null;
        }

        $this->validate([
            'sessionForm_date' => ['required', 'date'],
            'sessionForm_duration' => ['nullable', 'integer', 'min:1', 'max:480'],
            'sessionForm_pain_before' => ['nullable', 'integer', 'min:0', 'max:10'],
            'sessionForm_pain_after' => ['nullable', 'integer', 'min:0', 'max:10'],
            'sessionForm_progression' => ['nullable', 'string', 'max:500'],
            'sessionForm_notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $data = new CreateSessionData(
            injuryId: $this->case->id,
            therapistId: (int) auth()->id(),
            sessionDate: $this->sessionForm_date,
            durationMinutes: $this->sessionForm_duration,
            painLevelBefore: $this->sessionForm_pain_before,
            painLevelAfter: $this->sessionForm_pain_after,
            progressionEvaluation: $this->sessionForm_progression === '' ? null : $this->sessionForm_progression,
            notes: $this->sessionForm_notes === '' ? null : $this->sessionForm_notes,
        );

        app(CreateSessionAction::class)->execute($data);

        $this->showSessionModal = false;
        $this->loadSessions();
        $this->case = $this->case->fresh() ?? $this->case;
        $this->case->load([
            'documents',
            'physicalAssessments',
            'lifestyles',
            'psychologicalRecords',
        ]);
        $this->dispatch('notify', message: 'Session added successfully.');
    }

    public function editCaseInfo(): void
    {
        $this->editingCaseInfo = true;
    }

    public function cancelCaseInfo(): void
    {
        $this->editingCaseInfo = false;
        $this->initCaseEditFields();
    }

    public function saveCaseInfo(): void
    {
        $this->validate([
            'caseEdit_diagnose' => ['nullable', 'string', 'max:5000'],
            'caseEdit_injury_type' => ['nullable', 'string', 'max:255'],
            'caseEdit_cause' => ['nullable', 'string', 'max:255'],
            'caseEdit_notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $data = new UpdateCaseData(
            title: $this->case->title,
            diagnose: $this->caseEdit_diagnose,
            injuryType: $this->caseEdit_injury_type,
            bodyArea: $this->case->body_area,
            severity: $this->case->severity,
            cause: $this->caseEdit_cause,
            injuryDate: $this->case->injury_date?->format('Y-m-d'),
            notes: $this->caseEdit_notes,
            status: $this->case->status,
            endDate: $this->case->end_date?->format('Y-m-d'),
        );

        app(UpdateCaseAction::class)->execute($this->case, $data);

        $this->case = $this->case->fresh() ?? $this->case;
        $this->case->load([
            'documents',
            'physicalAssessments',
            'lifestyles',
            'psychologicalRecords',
        ]);
        $this->editingCaseInfo = false;
        $this->dispatch('notify', message: 'Case info updated.');
    }

    public function confirmCloseCase(): void
    {
        $this->showCloseConfirm = true;
    }

    public function cancelCloseCase(): void
    {
        $this->showCloseConfirm = false;
    }

    public function closeCase(): void
    {
        $this->case = app(CloseCaseAction::class)->execute($this->case);
        $this->case->load([
            'documents',
            'physicalAssessments',
            'lifestyles',
            'psychologicalRecords',
        ]);
        $this->showCloseConfirm = false;
        $this->dispatch('notify', message: 'Case closed.');
    }

    public function openDeleteCaseModal(): void
    {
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
        if ($this->deleteConfirmText !== 'DELETE') {
            return;
        }

        $this->authorizePatientOwnership((int) $this->patient->id);
        $this->authorizeCaseBelongsToPatient($this->case->id, (int) $this->patient->user_id);

        app(DeleteCaseAction::class)->execute($this->case->id);

        session()->flash('success', 'Case deleted successfully.');

        $this->redirect(
            PatientCases::getUrl(['patient_id' => $this->encryptedPatientId], panel: 'physio')
        );
    }

    public function reopenCase(): void
    {
        $data = new UpdateCaseData(
            title: $this->case->title,
            diagnose: $this->case->diagnose,
            injuryType: $this->case->injury_type,
            bodyArea: $this->case->body_area,
            severity: $this->case->severity,
            cause: $this->case->cause,
            injuryDate: $this->case->injury_date?->format('Y-m-d'),
            notes: $this->case->notes,
            status: 'active',
            endDate: null,
        );

        app(UpdateCaseAction::class)->execute($this->case, $data);

        $this->case = $this->case->fresh() ?? $this->case;
        $this->case->load([
            'documents',
            'physicalAssessments',
            'lifestyles',
            'psychologicalRecords',
        ]);
        $this->dispatch('notify', message: 'Case reopened.');
    }

    public function openDocumentUpload(): void
    {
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
        $this->validate([
            'caseUploadFile' => [
                'required',
                'file',
                'mimes:pdf,jpg,jpeg,png',
                'max:10240',
            ],
            'caseUploadCategory' => ['nullable', 'string', 'max:100'],
        ]);

        $file = $this->caseUploadFile;
        if (! $file instanceof TemporaryUploadedFile) {
            $this->addError('caseUploadFile', 'Please wait for the file to finish processing, then try again.');

            return;
        }

        $fileName = $file->getClientOriginalName();
        $fileExt = strtolower($file->getClientOriginalExtension());
        $path = $file->store('case-documents', 'r2');
        $fileUrl = env('AWS_URL').'/'.$path;

        $data = new UploadInjuryDocumentData(
            injuryId: $this->case->id,
            uploadedBy: (int) auth()->id(),
            fileUrl: $fileUrl,
            fileName: $fileName,
            fileType: $fileExt,
            category: $this->caseUploadCategory ?: null,
        );

        app(UploadInjuryDocumentAction::class)->execute($data);

        $this->showDocumentUpload = false;
        $this->caseUploadFile = null;
        $this->caseUploadCategory = null;

        $this->case = $this->case->fresh() ?? $this->case;
        $this->case->load([
            'documents',
            'physicalAssessments',
            'lifestyles',
            'psychologicalRecords',
        ]);

        $this->dispatch('notify', message: 'Document uploaded successfully.');
    }

    public function confirmDeleteDocument(int $id): void
    {
        $this->deletingDocumentId = $id;
    }

    public function cancelDeleteDocument(): void
    {
        $this->deletingDocumentId = null;
    }

    public function deleteCaseDocument(): void
    {
        $document = app(IInjuryDocumentService::class)
            ->findById((int) $this->deletingDocumentId);

        if (! $document instanceof InjuryDocument) {
            return;
        }

        if ($document->injury_id !== $this->case->id) {
            return;
        }

        $this->deleteStoredFile($document->file_url);

        app(DeleteInjuryDocumentAction::class)->execute($document);

        $this->deletingDocumentId = null;
        $this->reloadCaseWithRelations();
        $this->dispatch('notify', message: 'Document deleted.');
    }

    private function reloadCaseWithRelations(): void
    {
        $this->case = $this->case->fresh() ?? $this->case;
        $this->case->load([
            'documents',
            'physicalAssessments',
            'lifestyles',
            'psychologicalRecords',
        ]);
    }

    private function deleteStoredFile(string $fileUrl): void
    {
        $baseUrl = rtrim((string) env('AWS_URL'), '/');

        if ($baseUrl !== '' && str_starts_with($fileUrl, $baseUrl)) {
            $path = ltrim(substr($fileUrl, strlen($baseUrl)), '/');
            Storage::disk('r2')->delete($path);

            return;
        }

        if (str_contains($fileUrl, '/storage/')) {
            $path = str_replace('/storage/', '', parse_url($fileUrl, PHP_URL_PATH) ?? $fileUrl);
            Storage::disk('public')->delete($path);
        }
    }
}
