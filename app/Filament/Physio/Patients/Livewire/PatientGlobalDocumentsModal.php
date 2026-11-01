<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Livewire;

use App\Core\Support\EncryptedId;
use App\Core\Support\Traits\AuthorizesPhysioPatientAccess;
use App\Domains\Injuries\Actions\DeleteInjuryDocumentAction;
use App\Domains\Injuries\Actions\UploadInjuryDocumentFileAction;
use App\Domains\Injuries\DTO\UploadInjuryDocumentFileData;
use App\Domains\Injuries\Exceptions\InjuryDocumentFileNotFoundException;
use App\Domains\Injuries\Exceptions\InvalidCaseStateException;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Models\InjuryDocument;
use App\Domains\Injuries\Services\InjuryDocumentService;
use App\Domains\Injuries\Services\InjuryService;
use App\Domains\Injuries\Support\CaseMutationGuard;
use App\Domains\Patients\Actions\DeletePatientDocumentAction;
use App\Domains\Patients\Actions\UploadPatientDocumentFileAction;
use App\Domains\Patients\Exceptions\PatientDocumentFileNotFoundException;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Models\PatientDocument;
use App\Domains\Patients\Requests\PatientDocumentRecordRules;
use App\Domains\Patients\Services\PatientDocumentService;
use App\Domains\Patients\Services\PatientService;
use App\Domains\Storage\Models\FileUsage;
use App\Filament\Concerns\NotifiesWithFilament;
use App\Filament\Physio\Patients\Support\PatientGlobalDocumentTree;
use App\Filament\Support\DocumentFileUsageGuard;
use App\Filament\Support\DocumentUploadFailureHandler;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Throwable;

final class PatientGlobalDocumentsModal extends Component
{
    use AuthorizesPhysioPatientAccess;
    use NotifiesWithFilament;
    use WithFileUploads;

    public string $encryptedPatientId = '';

    #[Locked]
    public int $patientId = 0;

    #[Locked]
    public int $patientUserId = 0;

    public string $patientName = '';

    public string $uploadGroup = 'general';

    /** @var array<int, mixed> */
    public array $globalUploadFiles = [];

    public function mount(string $encryptedPatientId): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $this->encryptedPatientId = $encryptedPatientId;
        $this->patientId = EncryptedId::decode($encryptedPatientId);
        $this->authorizePatientOwnership($this->patientId);

        $patient = $this->patientOrAbort();
        $this->authorize('view', $patient);
        $this->patientUserId = (int) $patient->user_id;
        $this->patientName = trim($patient->fullName()) !== '' ? $patient->fullName() : 'Patient';
    }

    public function updatedGlobalUploadFiles(): void
    {
        if ($this->globalUploadFiles === []) {
            return;
        }

        $this->uploadGlobalDocument();
    }

    public function uploadGlobalDocument(): void
    {
        $message = '';

        try {
            $patient = $this->patientOrAbort();
            $this->authorize('update', $patient);
            $this->authorize('create', FileUsage::class);

            $this->validate([
                'uploadGroup' => ['required', 'string'],
                'globalUploadFiles' => ['required', 'array', 'min:1'],
                'globalUploadFiles.*' => [
                    'file',
                    'mimes:'.PatientDocumentRecordRules::ALLOWED_MIMES,
                    'max:'.PatientDocumentRecordRules::MAX_FILE_SIZE_KB,
                ],
            ], [
                'uploadGroup.required' => 'Pick a group, then add files.',
                'globalUploadFiles.required' => 'Please choose a file to upload.',
                'globalUploadFiles.*.mimes' => 'Only PDF, JPG, PNG, and WEBP files are allowed.',
                'globalUploadFiles.*.max' => 'File size may not exceed 20MB.',
            ]);

            $therapistProfile = auth()->user()?->therapistProfile;
            if ($therapistProfile === null) {
                abort(403);
            }

            $groupTitle = $this->uploadGroupTitle();
            $saved = 0;

            foreach ($this->globalUploadFiles as $file) {
                if (! $file instanceof TemporaryUploadedFile) {
                    $this->notifyError('Please wait for the file to finish processing, then try again.');
                    $this->addError('globalUploadFiles', 'Please wait for the file to finish processing, then try again.');

                    return;
                }

                if ($this->uploadGroup === 'general') {
                    app(UploadPatientDocumentFileAction::class)->execute(
                        file: $file,
                        therapistProfileId: (int) $therapistProfile->id,
                        patientId: (int) $patient->id,
                        category: '',
                        uploadedBy: (int) auth()->id(),
                    );
                } else {
                    $case = $this->openCaseFromGroupOrFail($patient);
                    $this->authorize('update', $case);

                    app(UploadInjuryDocumentFileAction::class)->execute(
                        new UploadInjuryDocumentFileData(
                            injuryId: (int) $case->id,
                            uploadedBy: (int) auth()->id(),
                            file: $file,
                            category: null,
                        ),
                    );
                }

                $saved++;
            }

            $message = $saved === 1
                ? '1 file added to '.$groupTitle
                : $saved.' files added to '.$groupTitle;
            $this->notifySuccess($message);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (InvalidCaseStateException $exception) {
            $this->notifyError($exception->getMessage());
            $this->addError('uploadGroup', $exception->getMessage());
        } catch (Throwable $exception) {
            if (DocumentUploadFailureHandler::handle(
                $exception,
                'globalUploadFiles',
                fn (string $message): mixed => $this->notifyError($message),
                fn (string $field, string $message): mixed => $this->addError($field, $message),
            )) {
                return;
            }

            throw $exception;
        } finally {
            $this->reset('globalUploadFiles');
            unset($this->documentGroups);
            $this->dispatch('global-documents-settled', groups: $this->documentGroups, message: $message);
        }
    }

    public function downloadGlobalDocument(string $kind, int $documentId): ?string
    {
        $patient = $this->patientOrAbort();
        $this->authorize('view', $patient);

        try {
            $url = $kind === 'case'
                ? $this->caseDownloadUrl($patient, $documentId)
                : $this->generalDownloadUrl($patient, $documentId);
        } catch (PatientDocumentFileNotFoundException|InjuryDocumentFileNotFoundException) {
            $this->notifyError('This file could not be found. It may have been removed from storage.');

            return null;
        }

        $this->dispatch('global-document-download', url: $url);

        return $url;
    }

    public function deleteGlobalDocument(string $kind, int $documentId): void
    {
        $patient = $this->patientOrAbort();
        $this->authorize('update', $patient);

        $therapistProfile = auth()->user()?->therapistProfile;
        if ($therapistProfile === null) {
            abort(403);
        }

        try {
            if ($kind === 'case') {
                $this->deleteCaseDocument($patient, $documentId, (int) $therapistProfile->id);
            } else {
                $this->deleteGeneralDocument($patient, $documentId, (int) $therapistProfile->id);
            }
        } catch (InvalidCaseStateException $exception) {
            $this->notifyError($exception->getMessage());

            return;
        } catch (ModelNotFoundException) {
            $this->notifyError('Document not found.');

            return;
        }

        $this->notifySuccess('Document deleted.');
        unset($this->documentGroups);
        $this->dispatch('global-documents-settled', groups: $this->documentGroups, message: 'Document deleted.');
    }

    private function uploadGroupTitle(): string
    {
        foreach ($this->documentGroups as $group) {
            if (($group['key'] ?? '') === $this->uploadGroup) {
                return (string) $group['title'];
            }
        }

        return 'General';
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getDocumentGroupsProperty(): array
    {
        if ($this->patientUserId <= 0) {
            return [];
        }

        return app(PatientGlobalDocumentTree::class)->forPatient(
            $this->patientUserId,
            $this->therapistUserId(),
        );
    }

    public function render(): View
    {
        return view('filament.physio.patients.livewire.patient-global-documents-modal');
    }

    private function patientOrAbort(): Patient
    {
        $this->authorizePatientOwnership($this->patientId);

        $patient = app(PatientService::class)->findForTherapist($this->patientId, $this->therapistUserId());
        if (! $patient instanceof Patient) {
            abort(404);
        }

        return $patient;
    }

    private function openCaseFromGroupOrFail(Patient $patient): Injury
    {
        $caseId = $this->caseIdFromGroup($this->uploadGroup);
        if ($caseId === null) {
            throw ValidationException::withMessages([
                'uploadGroup' => 'Pick a group, then add the file.',
            ]);
        }

        $case = app(InjuryService::class)->findCaseSummaryForTherapist(
            $caseId,
            (int) $patient->user_id,
            $this->therapistUserId(),
        );

        if (! $case instanceof Injury) {
            abort(403);
        }

        CaseMutationGuard::assertOpen($case, 'Cannot modify documents on a closed case.');

        return $case;
    }

    private function caseIdFromGroup(string $group): ?int
    {
        if (preg_match('/^case:(\d+)$/', $group, $matches) !== 1) {
            return null;
        }

        $caseId = (int) $matches[1];

        return $caseId > 0 ? $caseId : null;
    }

    private function generalDownloadUrl(Patient $patient, int $documentId): string
    {
        $document = $this->ownedGeneralDocument($patient, $documentId);
        if (! $document instanceof PatientDocument) {
            throw new PatientDocumentFileNotFoundException('Document not found.');
        }

        return app(PatientDocumentService::class)->temporaryDownloadUrl($document);
    }

    private function caseDownloadUrl(Patient $patient, int $documentId): string
    {
        $document = $this->ownedCaseDocument($patient, $documentId);
        if (! $document instanceof InjuryDocument) {
            throw new InjuryDocumentFileNotFoundException('Document not found.');
        }

        return app(InjuryDocumentService::class)->temporaryDownloadUrl($documentId);
    }

    private function deleteGeneralDocument(Patient $patient, int $documentId, int $therapistProfileId): void
    {
        $document = $this->ownedGeneralDocument($patient, $documentId);
        if (! $document instanceof PatientDocument) {
            throw new ModelNotFoundException;
        }

        DocumentFileUsageGuard::authorizeDeleteIfPresent(
            (string) $document->file_path,
            fn (string $ability, mixed $model): mixed => $this->authorize($ability, $model),
        );

        app(DeletePatientDocumentAction::class)->execute($documentId, $therapistProfileId);
    }

    private function deleteCaseDocument(Patient $patient, int $documentId, int $therapistProfileId): void
    {
        $document = $this->ownedCaseDocument($patient, $documentId);
        if (! $document instanceof InjuryDocument) {
            throw new ModelNotFoundException;
        }

        $case = app(InjuryService::class)->findCaseSummaryForTherapist(
            (int) $document->injury_id,
            (int) $patient->user_id,
            $this->therapistUserId(),
        );
        if (! $case instanceof Injury) {
            abort(403);
        }

        $this->authorize('update', $case);
        CaseMutationGuard::assertOpen($case, 'Cannot modify documents on a closed case.');

        DocumentFileUsageGuard::authorizeDeleteIfPresent(
            (string) $document->file_path,
            fn (string $ability, mixed $model): mixed => $this->authorize($ability, $model),
        );

        app(DeleteInjuryDocumentAction::class)->execute($documentId, $therapistProfileId);
    }

    private function ownedGeneralDocument(Patient $patient, int $documentId): ?PatientDocument
    {
        $document = app(PatientDocumentService::class)->findById($documentId);
        if (
            ! $document instanceof PatientDocument
            || (int) $document->user_id !== (int) $patient->user_id
            || (int) $document->uploaded_by !== $this->therapistUserId()
        ) {
            return null;
        }

        return $document;
    }

    private function ownedCaseDocument(Patient $patient, int $documentId): ?InjuryDocument
    {
        $document = app(InjuryDocumentService::class)->findById($documentId);
        if (! $document instanceof InjuryDocument) {
            return null;
        }

        $case = app(InjuryService::class)->findCaseSummaryForTherapist(
            (int) $document->injury_id,
            (int) $patient->user_id,
            $this->therapistUserId(),
        );

        return $case instanceof Injury ? $document : null;
    }
}
