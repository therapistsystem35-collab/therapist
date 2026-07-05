<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Pages;

use App\Core\Support\Traits\AuthorizesPhysioPatientAccess;
use App\Core\Support\Traits\DecryptsRouteIds;
use App\Domains\Patients\Actions\DeletePatientDocumentAction;
use App\Domains\Patients\Actions\Patient\DownloadPatientDocumentAction;
use App\Domains\Patients\Actions\Patient\UpdatePatientDocumentAction;
use App\Domains\Patients\Actions\UploadPatientDocumentFileAction;
use App\Domains\Patients\Exceptions\PatientDocumentFileNotFoundException;
use App\Domains\Patients\Interface\Services\IPatientDocumentService;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Models\PatientDocument;
use App\Domains\Storage\Exceptions\StorageQuotaExceededException;
use App\Domains\Storage\Exceptions\UploadRateLimitException;
use App\Filament\Physio\Concerns\BuildsPhysioPatientBreadcrumbs;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class PatientFiles extends Page
{
    use AuthorizesPhysioPatientAccess;
    use BuildsPhysioPatientBreadcrumbs;
    use DecryptsRouteIds;
    use WithFileUploads;

    public const FILE_NAME_MAX_LENGTH = 200;

    public const TABLE_FILE_NAME_PREVIEW_LENGTH = 16;

    public const TABLE_CATEGORY_PREVIEW_LENGTH = 16;

    /** @var list<string> */
    public const DOCUMENT_CATEGORIES = [
        'X-ray',
        'MRI / CT scan',
        'Lab result',
        'Referral letter',
        'Insurance document',
        'Consent form',
        'Progress report',
        'Other',
    ];

    public string $encryptedPatientId = '';

    protected static ?string $slug = 'patients/documents';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = '';

    protected ?string $heading = '';

    protected ?string $subheading = '';

    protected string $view = 'filament.physio.patients.folders.documents';

    public Patient $patient;

    public Collection $documents;

    public bool $showUploadForm = false;

    public ?string $uploadCategory = null;

    public mixed $uploadFile = null;

    public ?int $deletingDocumentId = null;

    public ?int $editingDocumentId = null;

    public string $editFileName = '';

    public ?string $editCategory = null;

    public string $editFileExtension = '';

    public static function canAccess(): bool
    {
        return auth()->user()?->isPhysioTherapist() ?? false;
    }

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $patientId = $this->decryptPatientId();
        $this->encryptedPatientId = $this->encryptedPatientIdFromRequest($patientId);
        $this->authorizePatientOwnership($patientId);

        $patient = app(IPatientService::class)
            ->findForTherapist($patientId, $this->therapistUserId());
        if (! $patient) {
            abort(404);
        }

        $this->patient = $patient;
        $this->authorize('view', $this->patient);

        $this->loadDocuments();

        if (is_string(session('error')) && session('error') !== '') {
            $this->notifyError(session('error'));
        }
    }

    public function getTitle(): string
    {
        return 'Documents';
    }

    /**
     * @return list<array{label: string, url: string|null}>
     */
    public function getPageBreadcrumbItems(): array
    {
        return $this->patientSectionPageBreadcrumbItems(
            $this->patient,
            $this->encryptedPatientId,
            'Documents',
        );
    }

    /**
     * @return list<string>
     */
    public function documentCategories(): array
    {
        return self::DOCUMENT_CATEGORIES;
    }

    public function fileNameMaxLength(): int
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

    public function loadDocuments(): void
    {
        $this->documents = app(IPatientDocumentService::class)
            ->listForPatient((int) $this->patient->user_id);
    }

    public function openUploadForm(): void
    {
        $this->authorize('update', $this->patient);

        $this->showUploadForm = true;
        $this->uploadCategory = null;
        $this->uploadFile = null;
        $this->editingDocumentId = null;
        $this->deletingDocumentId = null;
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

        $this->validateDocument([
            'uploadFile' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:25600'],
            'uploadCategory' => ['nullable', 'string', 'max:100', Rule::in(self::DOCUMENT_CATEGORIES)],
        ], [
            'uploadFile.required' => 'Please choose a file to upload.',
            'uploadFile.mimes' => 'Only PDF, JPG, PNG, and WEBP files are allowed.',
            'uploadFile.max' => 'File size may not exceed 25MB.',
            'uploadCategory.in' => 'Please select a valid category.',
        ]);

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
            $this->loadDocuments();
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

        $this->validateDocument([
            'editFileName' => [
                'required',
                'string',
                'min:1',
                'max:'.self::FILE_NAME_MAX_LENGTH,
                'regex:/^[^\/\\\\.]+$/',
            ],
            'editCategory' => [
                'nullable',
                'string',
                Rule::in(self::DOCUMENT_CATEGORIES),
            ],
        ], [
            'editFileName.required' => 'File name cannot be empty.',
            'editFileName.max' => 'File name may not exceed '.self::FILE_NAME_MAX_LENGTH.' characters.',
            'editFileName.regex' => 'File name cannot contain dots, slashes, or path separators.',
            'editCategory.in' => 'Please select a valid category.',
        ]);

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

    public function confirmDelete(int $id): void
    {
        $this->authorize('update', $this->patient);

        $this->cancelEditDocument();
        $this->showUploadForm = false;
        $this->deletingDocumentId = $id;
    }

    public function cancelDelete(): void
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

    private function notifySuccess(string $message): void
    {
        Notification::make()
            ->title($message)
            ->success()
            ->send();
    }

    private function notifyError(string $message): void
    {
        Notification::make()
            ->title($message)
            ->danger()
            ->send();
    }

    private function notifyValidationFailure(ValidationException $exception): void
    {
        $messages = collect($exception->errors())
            ->flatten()
            ->take(3)
            ->implode("\n");

        Notification::make()
            ->title('Please fix the highlighted fields')
            ->body($messages !== '' ? $messages : null)
            ->danger()
            ->send();
    }

    private function findOwnedDocument(int $documentId): ?PatientDocument
    {
        $document = app(IPatientDocumentService::class)->findById($documentId);
        if (! $document instanceof PatientDocument || $document->user_id !== $this->patient->user_id) {
            return null;
        }

        return $document;
    }
}
