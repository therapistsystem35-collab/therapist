<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Pages;

use App\Core\Support\Traits\AuthorizesPhysioPatientAccess;
use App\Core\Support\Traits\DecryptsRouteIds;
use App\Domains\Patients\Actions\Patient\UpdatePatientSleepPatternAction;
use App\Domains\Patients\Actions\DeletePatientDocumentAction;
use App\Domains\Patients\Actions\Patient\DownloadPatientDocumentAction;
use App\Domains\Patients\Actions\Patient\UpdatePatientDocumentAction;
use App\Domains\Patients\Actions\UploadPatientDocumentFileAction;
use App\Domains\Patients\DTO\Patient\UpdatePatientSleepPatternData;
use App\Domains\Patients\Exceptions\PatientDocumentFileNotFoundException;
use App\Domains\Patients\Services\MedicalHistoryService;
use App\Domains\Patients\Services\PatientDocumentService;
use App\Domains\Patients\Services\PatientService;
use App\Domains\Patients\Services\RehabilitationService;
use App\Domains\Patients\Services\SurgicalHistoryService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Models\PatientDocument;
use App\Domains\Patients\Requests\PatientDocumentRecordRules;
use App\Domains\Patients\Requests\PatientSleepPatternRules;
use App\Domains\Patients\Support\SectionPaginationHelper;
use App\Domains\Storage\Exceptions\StorageQuotaExceededException;
use App\Domains\Storage\Exceptions\UploadRateLimitException;
use App\Domains\Storage\Models\FileUsage;
use App\Filament\Concerns\NotifiesWithFilament;
use App\Filament\Physio\Concerns\BuildsPhysioPatientBreadcrumbs;
use App\Filament\Physio\Patients\Concerns\ClearsMedicalHistorySiblingUi;
use App\Filament\Physio\Patients\Concerns\ManagesPatientGeneralMedicalHistory;
use App\Filament\Physio\Patients\Concerns\ManagesPatientMedications;
use App\Filament\Physio\Patients\Concerns\ManagesPatientRehabilitation;
use App\Filament\Physio\Patients\Concerns\ManagesPatientSurgicalHistory;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class PatientMedicalHistory extends Page
{
    use AuthorizesPhysioPatientAccess;
    use BuildsPhysioPatientBreadcrumbs;
    use ClearsMedicalHistorySiblingUi;
    use DecryptsRouteIds;
    use ManagesPatientGeneralMedicalHistory;
    use ManagesPatientMedications;
    use ManagesPatientRehabilitation;
    use ManagesPatientSurgicalHistory;
    use NotifiesWithFilament;
    use WithFileUploads;

    public const FILE_NAME_MAX_LENGTH = PatientDocumentRecordRules::FILE_NAME_MAX_LENGTH;

    public const SLEEP_PATTERN_MAX_LENGTH = PatientSleepPatternRules::SLEEP_PATTERN_MAX_LENGTH;

    public const TABLE_FILE_NAME_PREVIEW_LENGTH = 16;

    public const TABLE_CATEGORY_PREVIEW_LENGTH = 16;

    /** @var list<string> */
    public const DOCUMENT_CATEGORIES = PatientDocumentRecordRules::CATEGORIES;

    public string $encryptedPatientId = '';

    protected static ?string $slug = 'patients/medical-history';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = '';

    protected ?string $heading = '';

    protected ?string $subheading = '';

    protected string $view = 'filament.physio.patients.folders.medical-history';

    public static function canAccess(): bool
    {
        return auth()->user()?->isPhysioTherapist() ?? false;
    }

    public Patient $patient;

    public Collection $documents;

    /** @var array<string, bool> */
    public array $loadedSections = [];

    public ?string $loadingSection = null;

    public bool $showAddForm = false;

    public string $activeSection = 'chronic';

    public ?string $sleepPatternForm = null;

    public bool $editingSleepPattern = false;

    public bool $showUploadForm = false;

    public ?string $uploadCategory = null;

    public mixed $uploadFile = null;

    public ?int $deletingDocumentId = null;

    public ?int $editingDocumentId = null;

    public string $editFileName = '';

    public ?string $editCategory = null;

    public string $editFileExtension = '';

    public int $documentsPage = 1;

    public int $documentsPerPage = 10;

    public int $documentTotal = 0;

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $patientId = $this->decryptPatientId();
        $this->encryptedPatientId = $this->encryptedPatientIdFromRequest($patientId);
        $this->authorizePatientOwnership($patientId);

        $patient = app(PatientService::class)
            ->findForTherapist($patientId, $this->therapistUserId());
        if (! $patient) {
            abort(404);
        }

        $this->patient = $patient;
        $this->authorize('view', $this->patient);

        $this->sleepPatternForm = $patient->sleep_pattern;

        $this->chronicRecords = new Collection;
        $this->allergyRecords = new Collection;
        $this->rehabRecords = new Collection;
        $this->surgicalRecords = new Collection;
        $this->medicationRecords = new Collection;
        $this->documents = new Collection;

        $this->refreshSectionCounts();
        $this->loadChronicPage();
        $this->loadAllergyPage();
        $this->loadedSections['chronic'] = true;
        $this->loadedSections['allergy'] = true;

        if (is_string(session('error')) && session('error') !== '') {
            $this->notifyError(session('error'));
        }
    }

    /**
     * @return list<array{label: string, url: string|null}>
     */
    public function getPageBreadcrumbItems(): array
    {
        return $this->patientSectionPageBreadcrumbItems(
            $this->patient,
            $this->encryptedPatientId,
            'Health Profile',
        );
    }

    public function loadSection(string $section): void
    {
        if (($this->loadedSections[$section] ?? false) === true) {
            return;
        }

        if (! in_array($section, ['rehab', 'surgical', 'medications', 'documents'], true)) {
            return;
        }

        $this->loadingSection = $section;

        match ($section) {
            'rehab' => $this->loadRehabPage(),
            'surgical' => $this->loadSurgicalPage(),
            'medications' => $this->reloadMedicationSection(),
            'documents' => $this->reloadDocumentsSection(),
            default => null,
        };

        $this->loadedSections[$section] = true;
        $this->loadingSection = null;

        if ($section !== 'documents') {
            $this->dispatch('load-mh-section', section: $section);
        }
    }

    public function loadDocuments(): void
    {
        $this->reloadDocumentsSection();
    }

    public function showAdd(string $section = 'chronic'): void
    {
        $this->authorize('update', $this->patient);
        $this->activeSection = $section;
        $this->showAddForm = true;
        $this->editingId = null;
        $this->deletingId = null;
        $this->rehabEditingId = null;
        $this->rehabDeletingId = null;
        $this->surgicalEditingId = null;
        $this->surgicalDeletingId = null;
        $this->clearDocumentUiState();
        $this->clearMedicationUiState();
        $this->editingSleepPattern = false;
        $this->resetAddForm();

        if ($section === 'chronic') {
            $this->chronicPage = $this->chronicLastPage;
            $this->loadChronicPage();
        } elseif ($section === 'allergy') {
            $this->allergyPage = $this->allergyLastPage;
            $this->loadAllergyPage();
        } elseif (in_array($section, ['rehab', 'surgical'], true)) {
            $this->loadSection($section);
        }
    }

    public function cancelAdd(): void
    {
        $this->showAddForm = false;
        $this->resetAddForm();
    }

    public function cancelAddForTabSwitch(string $section): void
    {
        $this->showAddForm = false;
        $this->activeSection = $section;
        $this->resetAddForm();
        $this->dispatch('mh-cancel-add-for-tab', section: $section);
    }

    public function resetAddForm(): void
    {
        $this->form_chronic_disease = null;
        $this->form_allergies = null;
        $this->form_chronic_notes = null;
        $this->form_allergy_notes = null;
        $this->form_chronic_since = null;
        $this->form_allergy_since = null;
        $this->form_rehab_notes = null;
        $this->form_condition = null;
        $this->form_treatment_type = null;
        $this->form_duration = null;
        $this->form_clinic = null;
        $this->form_surgery_name = null;
        $this->form_surgery_date = null;
        $this->form_hospital = null;
        $this->form_surgeon = null;
        $this->form_surgical_notes = null;
    }

    #[On('medical-history-updated')]
    public function handleMedicalHistoryUpdated(?string $section = null): void
    {
        $this->refreshSectionCounts();

        if ($section === 'medications' || $section === null) {
            if (($this->loadedSections['medications'] ?? false) === true) {
                $this->reloadMedicationSection();
            }
        }
    }

    public function sleepPatternMaxLength(): int
    {
        return self::SLEEP_PATTERN_MAX_LENGTH;
    }

    public function saveSleepPattern(): void
    {
        $this->authorize('update', $this->patient);

        try {
            $this->validate(
                PatientSleepPatternRules::rules(),
                PatientSleepPatternRules::messages(),
            );
        } catch (ValidationException $exception) {
            $this->notifyValidationFailure($exception);

            throw $exception;
        }

        $updated = app(UpdatePatientSleepPatternAction::class)->execute(
            $this->patient,
            new UpdatePatientSleepPatternData(
                sleepPattern: $this->emptyToNull($this->sleepPatternForm),
            ),
        );

        $this->patient = $updated;
        $this->sleepPatternForm = $updated->sleep_pattern;
        $this->editingSleepPattern = false;

        $this->notifySuccess('Sleep pattern saved.');
    }

    public function editSleepPattern(): void
    {
        $this->authorize('update', $this->patient);
        $this->editingSleepPattern = true;
        $this->sleepPatternForm = $this->patient->sleep_pattern;
        $this->clearClinicalEditState();
        $this->clearDocumentUiState();
    }

    public function cancelEditSleepPattern(): void
    {
        $this->editingSleepPattern = false;
        $this->sleepPatternForm = $this->patient->sleep_pattern;
        $this->resetValidation(['sleepPatternForm']);
    }

    /**
     * @return list<string>
     */
    public function documentCategories(): array
    {
        return self::DOCUMENT_CATEGORIES;
    }

    public function documentFileNameMaxLength(): int
    {
        return self::FILE_NAME_MAX_LENGTH;
    }

    public function formatFileNamePreview(?string $fileName): string
    {
        if (! filled($fileName)) {
            return 'Unknown';
        }

        return Str::limit((string) $fileName, self::TABLE_FILE_NAME_PREVIEW_LENGTH);
    }

    public function formatCategoryPreview(?string $category): string
    {
        if (! filled($category)) {
            return '';
        }

        return Str::limit((string) $category, self::TABLE_CATEGORY_PREVIEW_LENGTH);
    }

    public function isFileNameTruncated(?string $fileName): bool
    {
        if (! filled($fileName)) {
            return false;
        }

        return mb_strlen((string) $fileName) > self::TABLE_FILE_NAME_PREVIEW_LENGTH;
    }

    public function isCategoryTruncated(?string $category): bool
    {
        if (! filled($category)) {
            return false;
        }

        return mb_strlen((string) $category) > self::TABLE_CATEGORY_PREVIEW_LENGTH;
    }

    public function openUploadForm(): void
    {
        $this->authorize('update', $this->patient);

        $this->showUploadForm = true;
        $this->uploadCategory = null;
        $this->uploadFile = null;
        $this->editingDocumentId = null;
        $this->deletingDocumentId = null;
        $this->clearClinicalEditState();
    }

    public function cancelUpload(): void
    {
        $this->showUploadForm = false;
        $this->uploadCategory = null;
        $this->uploadFile = null;
        $this->resetValidation(['uploadFile', 'uploadCategory']);
    }

    public function uploadDocument(): void
    {
        $this->authorize('update', $this->patient);
        $this->authorize('create', FileUsage::class);

        $this->validateDocument(
            PatientDocumentRecordRules::uploadRules(),
            PatientDocumentRecordRules::uploadMessages(),
        );

        if (! $this->uploadFile instanceof TemporaryUploadedFile) {
            $this->notifyError('Please wait for the file to finish processing, then try again.');
            $this->addError('uploadFile', 'Please wait for the file to finish processing, then try again.');

            return;
        }

        $therapistProfile = auth()->user()?->therapistProfile;
        if ($therapistProfile === null) {
            abort(403);
        }

        try {
            app(UploadPatientDocumentFileAction::class)->execute(
                file: $this->uploadFile,
                therapistProfileId: (int) $therapistProfile->id,
                patientId: (int) $this->patient->id,
                category: $this->uploadCategory ?? '',
                uploadedBy: (int) auth()->id(),
            );

            $this->reset('uploadFile', 'uploadCategory');
            $this->showUploadForm = false;
            $this->documentsPage = 1;
            $this->loadDocuments();
            $this->dispatch('mh-upload-saved');
            $this->notifySuccess('Document uploaded successfully.');
        } catch (StorageQuotaExceededException $exception) {
            $this->notifyError($exception->getMessage());
        } catch (UploadRateLimitException $exception) {
            $this->notifyError($exception->getMessage());
        } catch (\InvalidArgumentException $exception) {
            $this->notifyError($exception->getMessage());
            $this->addError('uploadFile', $exception->getMessage());
        }
    }

    public function downloadDocument(int $documentId): mixed
    {
        $this->authorize('view', $this->patient);

        $document = $this->findOwnedDocument($documentId);
        if (! $document instanceof PatientDocument) {
            $this->notifyError('Document not found.');

            return null;
        }

        try {
            $signedUrl = app(DownloadPatientDocumentAction::class)->execute($document);
        } catch (PatientDocumentFileNotFoundException) {
            $this->notifyError('This file could not be found. It may have been removed from storage.');

            return null;
        }

        return redirect()->away($signedUrl);
    }

    public function startEditDocument(int $documentId): void
    {
        $this->authorize('update', $this->patient);

        $document = $this->findOwnedDocument($documentId);
        if (! $document instanceof PatientDocument) {
            $this->notifyError('Document not found.');

            return;
        }

        $this->deletingDocumentId = null;
        $this->showUploadForm = false;
        $this->clearClinicalEditState();

        $pathInfo = pathinfo($document->file_name);
        $this->editFileName = $pathInfo['filename'] ?? $document->file_name;
        $this->editFileExtension = isset($pathInfo['extension']) && $pathInfo['extension'] !== ''
            ? '.'.$pathInfo['extension']
            : '';
        $this->editCategory = $document->category;
        $this->editingDocumentId = $documentId;

        $this->resetValidation();
    }

    public function cancelEditDocument(): void
    {
        $this->editingDocumentId = null;
        $this->editFileName = '';
        $this->editFileExtension = '';
        $this->editCategory = null;
        $this->resetValidation();
    }

    public function saveDocumentEdit(): void
    {
        $this->authorize('update', $this->patient);

        if ($this->editingDocumentId === null) {
            $this->notifyError('Document not found.');

            return;
        }

        $document = $this->findOwnedDocument($this->editingDocumentId);
        if (! $document instanceof PatientDocument) {
            $this->notifyError('Document not found.');

            return;
        }

        $this->validateDocument(
            PatientDocumentRecordRules::editRules(),
            PatientDocumentRecordRules::editMessages(),
        );

        app(UpdatePatientDocumentAction::class)->execute(
            documentId: $this->editingDocumentId,
            fileName: trim($this->editFileName).$this->editFileExtension,
            category: $this->editCategory !== '' && $this->editCategory !== null
                ? $this->editCategory
                : null,
        );

        $this->cancelEditDocument();
        $this->loadDocuments();
        $this->notifySuccess('Document updated.');
    }

    public function confirmDeleteDocument(int $id): void
    {
        $this->authorize('update', $this->patient);

        $this->cancelEditDocument();
        $this->showUploadForm = false;
        $this->clearClinicalEditState();
        $this->deletingDocumentId = $id;
    }

    public function cancelDeleteDocument(): void
    {
        $this->deletingDocumentId = null;
    }

    public function deleteDocument(int $documentId): void
    {
        $this->authorize('update', $this->patient);

        $document = $this->findOwnedDocument($documentId);
        if (! $document instanceof PatientDocument) {
            $this->notifyError('Document not found.');

            return;
        }

        $fileUsage = FileUsage::query()->where('file_path', $document->file_path)->first();
        if ($fileUsage instanceof FileUsage) {
            $this->authorize('delete', $fileUsage);
        }

        $therapistProfile = auth()->user()?->therapistProfile;
        if ($therapistProfile === null) {
            abort(403);
        }

        try {
            app(DeletePatientDocumentAction::class)->execute(
                documentId: $documentId,
                therapistProfileId: (int) $therapistProfile->id,
            );

            $this->deletingDocumentId = null;
            $this->loadDocuments();
            $this->notifySuccess('Document deleted.');
        } catch (ModelNotFoundException) {
            $this->notifyError('Document not found.');
        }
    }

    public function getDocumentsLastPageProperty(): int
    {
        return SectionPaginationHelper::lastPage($this->documentTotal, $this->documentsPerPage);
    }

    public function getEffectiveDocumentsPageProperty(): int
    {
        return SectionPaginationHelper::effectivePage($this->documentsPage, $this->documentsLastPage);
    }

    public function gotoDocumentsPage(int $page): void
    {
        $this->documentsPage = SectionPaginationHelper::clampPage($page, $this->documentTotal, $this->documentsPerPage);
        $this->loadDocumentsPage();
    }

    private function refreshSectionCounts(): void
    {
        $userId = $this->patient->user_id;

        $this->chronicTotal = app(MedicalHistoryService::class)->countChronicForPatient($userId);
        $this->allergyTotal = app(MedicalHistoryService::class)->countAllergiesForPatient($userId);
        $this->rehabTotal = app(RehabilitationService::class)->countForPatient($userId);
        $this->surgicalTotal = app(SurgicalHistoryService::class)->countForPatient($userId);
    }

    private function loadDocumentsPage(): void
    {
        $this->documents = app(PatientDocumentService::class)
            ->paginateForPatient(
                (int) $this->patient->user_id,
                $this->effectiveDocumentsPage,
                $this->documentsPerPage,
            );
        $this->loadedSections['documents'] = true;
    }

    private function reloadDocumentsSection(): void
    {
        $this->documentTotal = app(PatientDocumentService::class)
            ->countForPatient((int) $this->patient->user_id);
        $this->loadDocumentsPage();
    }

    private function completeInlineAddForm(): void
    {
        $this->showAddForm = false;
        $this->resetAddForm();
        $this->dispatch('mh-add-saved');
    }

    private function findOwnedDocument(int $documentId): ?PatientDocument
    {
        $document = app(PatientDocumentService::class)->findById($documentId);
        if (! $document instanceof PatientDocument || $document->user_id !== $this->patient->user_id) {
            return null;
        }

        return $document;
    }

    private function clearDocumentUiState(): void
    {
        $this->showUploadForm = false;
        $this->uploadCategory = null;
        $this->uploadFile = null;
        $this->editingDocumentId = null;
        $this->deletingDocumentId = null;
        $this->editFileName = '';
        $this->editFileExtension = '';
        $this->editCategory = null;
    }

    private function clearMedicationUiState(): void
    {
        $this->showAddMedication = false;
        $this->editingMedicationId = null;
        $this->deletingMedicationId = null;
    }

    private function clearClinicalEditState(): void
    {
        $this->showAddForm = false;
        $this->editingId = null;
        $this->deletingId = null;
        $this->rehabEditingId = null;
        $this->rehabDeletingId = null;
        $this->surgicalEditingId = null;
        $this->surgicalDeletingId = null;
        $this->editingSleepPattern = false;
        $this->clearMedicationUiState();
        $this->resetAddForm();
    }

    /**
     * @param  array<string, array<int, mixed>>  $rules
     * @param  array<string, string>  $messages
     */
    private function validateDocument(array $rules, array $messages = []): void
    {
        try {
            $this->validate($rules, $messages);
        } catch (ValidationException $exception) {
            $this->notifyValidationFailure($exception);

            throw $exception;
        }
    }

    private function emptyToNull(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
