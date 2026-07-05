<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Pages;

use App\Core\Support\EncryptedId;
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
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class PatientFiles extends Page
{
    use AuthorizesPhysioPatientAccess;
    use BuildsPhysioPatientBreadcrumbs;
    use DecryptsRouteIds;
    use WithFileUploads;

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
    }

    public function cancelUpload(): void
    {
        $this->showUploadForm = false;
        $this->uploadCategory = null;
        $this->uploadFile = null;
    }

    public function uploadDocument(): void
    {
        $this->authorize('update', $this->patient);

        $this->validate([
            'uploadFile' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:25600'],
            'uploadCategory' => ['nullable', 'string', 'max:100'],
        ]);

        if (! $this->uploadFile instanceof TemporaryUploadedFile) {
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
            $this->dispatch('notify', type: 'success', message: 'Document uploaded successfully.');
        } catch (StorageQuotaExceededException $e) {
            $this->dispatch('notify', type: 'error', message: $e->getMessage());
        } catch (UploadRateLimitException $e) {
            $this->dispatch('notify', type: 'error', message: $e->getMessage());
        } catch (\InvalidArgumentException $e) {
            $this->addError('uploadFile', $e->getMessage());
        }
    }

    public function downloadDocument(int $documentId): mixed
    {
        $this->authorize('view', $this->patient);

        $document = app(IPatientDocumentService::class)->findById($documentId);
        abort_unless($document instanceof PatientDocument, 404);
        abort_unless($document->user_id === $this->patient->user_id, 403);

        try {
            $signedUrl = app(DownloadPatientDocumentAction::class)->execute($document);
        } catch (PatientDocumentFileNotFoundException) {
            $this->dispatch(
                'notify',
                message: 'This file could not be found. It may have been removed from storage.',
                error: true,
            );

            return null;
        }

        return redirect()->away($signedUrl);
    }

    public function startEditDocument(int $documentId): void
    {
        $this->authorize('update', $this->patient);

        $document = app(IPatientDocumentService::class)->findById($documentId);
        abort_unless($document instanceof PatientDocument, 404);
        abort_unless($document->user_id === $this->patient->user_id, 403);

        $this->deletingDocumentId = null;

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

        abort_unless($this->editingDocumentId !== null, 400);

        $document = app(IPatientDocumentService::class)->findById($this->editingDocumentId);
        abort_unless($document instanceof PatientDocument, 404);
        abort_unless($document->user_id === $this->patient->user_id, 403);

        $this->validate([
            'editFileName' => [
                'required',
                'string',
                'min:1',
                'max:200',
                'regex:/^[^\/\\\\.]+$/',
            ],
            'editCategory' => [
                'nullable',
                'string',
                'in:MRI,X-Ray,Scan,Referral Letter,Insurance,Lab Results,Report,Other',
            ],
        ], [
            'editFileName.required' => 'File name cannot be empty.',
            'editFileName.max' => 'File name is too long (max 200 characters).',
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
        $this->dispatch('notify', message: 'Document updated.');
    }

    public function confirmDelete(int $id): void
    {
        $this->authorize('update', $this->patient);

        $this->cancelEditDocument();
        $this->deletingDocumentId = $id;
    }

    public function cancelDelete(): void
    {
        $this->deletingDocumentId = null;
    }

    public function deleteDocument(int $documentId): void
    {
        $this->authorize('update', $this->patient);

        $document = app(IPatientDocumentService::class)->findById($documentId);
        abort_unless($document instanceof PatientDocument, 404);
        abort_unless($document->user_id === $this->patient->user_id, 403);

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
            $this->dispatch('notify', type: 'success', message: 'Document deleted.');
        } catch (ModelNotFoundException) {
            $this->dispatch('notify', type: 'error', message: 'Document not found.');
        }
    }
}
