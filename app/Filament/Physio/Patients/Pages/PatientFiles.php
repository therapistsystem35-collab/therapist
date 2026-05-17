<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Pages;

use App\Core\Support\ByteFormatter;
use App\Domains\Patients\Actions\DeletePatientDocumentAction;
use App\Domains\Patients\Actions\Patient\DownloadPatientDocumentAction;
use App\Domains\Patients\Actions\Patient\UpdatePatientDocumentAction;
use App\Domains\Patients\Actions\UploadPatientDocumentAction;
use App\Domains\Patients\Exceptions\PatientDocumentFileNotFoundException;
use App\Domains\Patients\Support\PatientDocumentStorage;
use App\Domains\Patients\DTO\UploadPatientDocumentData;
use App\Domains\Patients\Interface\Services\IPatientDocumentService;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Models\Patient;
use App\Core\Support\EncryptedId;
use App\Core\Support\Traits\AuthorizesPhysioPatientAccess;
use App\Core\Support\Traits\DecryptsRouteIds;
use App\Domains\Patients\Models\PatientDocument;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class PatientFiles extends Page
{
    use AuthorizesPhysioPatientAccess;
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
        $this->encryptedPatientId = EncryptedId::encode($patientId);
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
            'uploadFile' => [
                'required',
                'file',
                'mimes:pdf,jpg,jpeg,png',
                'max:10240',
            ],
            'uploadCategory' => ['nullable', 'string', 'max:100'],
        ]);

        $file = $this->uploadFile;
        if (! $file instanceof TemporaryUploadedFile) {
            $this->addError('uploadFile', 'Please wait for the file to finish processing, then try again.');

            return;
        }

        $fileName = $file->getClientOriginalName();
        $fileType = strtolower($file->getClientOriginalExtension());
        $extension = $file->getClientOriginalExtension();
        $storagePath = 'patient-documents/'.Str::random(40).'.'.$extension;

        PatientDocumentStorage::disk()->put(
            $storagePath,
            $file->get(),
            'private',
        );

        $fileSize = (int) $file->getSize();
        if ($fileSize <= 0) {
            $fileSize = (int) PatientDocumentStorage::disk()->size($storagePath);
        }

        $data = new UploadPatientDocumentData(
            patientUserId: (int) $this->patient->user_id,
            uploadedBy: (int) auth()->id(),
            filePath: $storagePath,
            fileName: $fileName,
            fileType: $fileType,
            category: $this->uploadCategory ?: null,
            fileSize: $fileSize,
            formattedFileSize: ByteFormatter::format($fileSize),
        );

        app(UploadPatientDocumentAction::class)->execute($data);

        $this->showUploadForm = false;
        $this->uploadFile = null;
        $this->uploadCategory = null;
        $this->loadDocuments();
        $this->dispatch('notify', message: 'Document uploaded successfully.');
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

    public function deleteDocument(): void
    {
        $this->authorize('update', $this->patient);

        $document = app(IPatientDocumentService::class)
            ->findById((int) $this->deletingDocumentId);

        if (! $document instanceof PatientDocument) {
            return;
        }

        if ($document->user_id !== $this->patient->user_id) {
            return;
        }

        $this->deleteStoredFile($document->file_path);

        app(DeletePatientDocumentAction::class)->execute($document);

        $this->deletingDocumentId = null;
        $this->loadDocuments();
        $this->dispatch('notify', message: 'Document deleted.');
    }

    private function deleteStoredFile(string $filePath): void
    {
        $filePath = PatientDocumentStorage::normalizePath($filePath);

        if ($filePath !== '') {
            PatientDocumentStorage::disk()->delete($filePath);
        }
    }
}
