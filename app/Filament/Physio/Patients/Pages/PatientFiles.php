<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Pages;

use App\Domains\Patients\Actions\DeletePatientDocumentAction;
use App\Domains\Patients\Actions\UploadPatientDocumentAction;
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
use Illuminate\Support\Facades\Storage;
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
        $path = $file->store('patient-documents', 'r2');
        $fileUrl = env('AWS_URL').'/'.$path;

        $data = new UploadPatientDocumentData(
            patientUserId: (int) $this->patient->user_id,
            uploadedBy: (int) auth()->id(),
            fileUrl: $fileUrl,
            fileName: $fileName,
            fileType: $fileType,
            category: $this->uploadCategory ?: null,
        );

        app(UploadPatientDocumentAction::class)->execute($data);

        $this->showUploadForm = false;
        $this->uploadFile = null;
        $this->uploadCategory = null;
        $this->loadDocuments();
        $this->dispatch('notify', message: 'Document uploaded successfully.');
    }

    public function confirmDelete(int $id): void
    {
        $this->authorize('update', $this->patient);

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

        $this->deleteStoredFile($document->file_url);

        app(DeletePatientDocumentAction::class)->execute($document);

        $this->deletingDocumentId = null;
        $this->loadDocuments();
        $this->dispatch('notify', message: 'Document deleted.');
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
