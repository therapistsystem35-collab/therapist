<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Concerns;

use App\Domains\Patients\Actions\DeletePatientDocumentAction;
use App\Domains\Patients\Actions\Patient\DownloadPatientDocumentAction;
use App\Domains\Patients\Actions\Patient\UpdatePatientDocumentAction;
use App\Domains\Patients\Actions\UploadPatientDocumentFileAction;
use App\Domains\Patients\Exceptions\PatientDocumentFileNotFoundException;
use App\Domains\Patients\Models\PatientDocument;
use App\Domains\Patients\Requests\PatientDocumentRecordRules;
use App\Domains\Patients\Services\PatientDocumentService;
use App\Domains\Patients\Support\SectionPaginationHelper;
use App\Domains\Storage\Exceptions\StorageQuotaExceededException;
use App\Domains\Storage\Exceptions\UploadRateLimitException;
use App\Domains\Storage\Models\FileUsage;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Patient document upload / edit / delete / download for Physio medical history.
 *
 * Host must expose `$this->patient`, `$this->loadedSections`, notify helpers,
 * and `clearClinicalEditState()` when coordinating with clinical edit UI.
 */
trait ManagesPatientDocuments
{
    public const FILE_NAME_MAX_LENGTH = PatientDocumentRecordRules::FILE_NAME_MAX_LENGTH;

    public const TABLE_FILE_NAME_PREVIEW_LENGTH = 16;

    public const TABLE_CATEGORY_PREVIEW_LENGTH = 16;

    /** @var list<string> */
    public const DOCUMENT_CATEGORIES = PatientDocumentRecordRules::CATEGORIES;

    public Collection $documents;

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

    public function loadDocuments(): void
    {
        $this->reloadDocumentsSection();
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
}
