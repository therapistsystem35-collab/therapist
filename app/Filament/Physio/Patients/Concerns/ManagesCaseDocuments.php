<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Concerns;

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Actions\DeleteInjuryDocumentAction;
use App\Domains\Injuries\Actions\UploadInjuryDocumentFileAction;
use App\Domains\Injuries\DTO\UploadInjuryDocumentFileData;
use App\Domains\Injuries\Exceptions\InjuryDocumentFileNotFoundException;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Models\InjuryDocument;
use App\Domains\Injuries\Services\InjuryDocumentService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Storage\Models\FileUsage;
use App\Filament\Support\DocumentFileUsageGuard;
use App\Filament\Support\DocumentTablePreview;
use App\Filament\Support\DocumentUploadFailureHandler;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Throwable;

/**
 * Case (injury) document upload / download / delete for Physio case surfaces.
 *
 * Table preview formatting: {@see DocumentTablePreview}.
 * FileUsage delete gate: {@see DocumentFileUsageGuard}.
 * Host keeps closed-case + injury authorize paths.
 */
trait ManagesCaseDocuments
{
    public bool $showDocumentUpload = false;

    public mixed $caseUploadFile = null;

    public ?string $caseUploadCategory = null;

    /**
     * #[Locked] — set only via confirmDeleteDocument() after belongs-to-case guard.
     */
    #[Locked]
    public ?int $deletingDocumentId = null;

    abstract public function getCaseProperty(): ?Injury;

    abstract public function getPatientProperty(): ?Patient;

    abstract protected function assertCaseOpenForMutation(string $message = 'This case is closed. Reopen the case to make changes.'): bool;

    abstract protected function notifySuccess(string $message): void;

    abstract protected function notifyError(string $message): void;

    public function formatFileNamePreview(?string $fileName): string
    {
        return DocumentTablePreview::fileName($fileName);
    }

    public function formatCategoryPreview(?string $category): string
    {
        return DocumentTablePreview::category($category);
    }

    public function isFileNameTruncated(?string $fileName): bool
    {
        return DocumentTablePreview::isFileNameTruncated($fileName);
    }

    public function isCategoryTruncated(?string $category): bool
    {
        return DocumentTablePreview::isCategoryTruncated($category);
    }

    public function openDocumentUpload(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            $this->dispatch('close-upload-case-document-modal');

            return;
        }

        $this->showDocumentUpload = true;
        $this->caseUploadFile = null;
        $this->caseUploadCategory = null;
        $this->resetValidation(['caseUploadFile', 'caseUploadCategory']);
    }

    public function cancelDocumentUpload(): void
    {
        $this->showDocumentUpload = false;
        $this->caseUploadFile = null;
        $this->caseUploadCategory = null;
        $this->resetValidation(['caseUploadFile', 'caseUploadCategory']);
        $this->dispatch('close-upload-case-document-modal');
    }

    public function resetDocumentUploadForm(): void
    {
        $this->cancelDocumentUpload();
    }

    public function uploadCaseDocument(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            return;
        }

        $case = $this->case;
        if ($case === null) {
            abort(404);
        }

        $this->authorize('update', $case);
        $this->authorize('create', FileUsage::class);

        $this->validate([
            'caseUploadFile' => [
                'required',
                'file',
                'mimes:pdf,jpg,jpeg,png,webp',
                'max:20480',
            ],
            'caseUploadCategory' => ['nullable', 'string', 'max:100'],
        ]);

        $file = $this->caseUploadFile;
        if (! $file instanceof TemporaryUploadedFile) {
            $message = 'Please wait for the file to finish uploading, then try again.';
            $this->addError('caseUploadFile', $message);
            $this->notifyError($message);

            return;
        }

        try {
            app(UploadInjuryDocumentFileAction::class)->execute(
                new UploadInjuryDocumentFileData(
                    injuryId: $case->id,
                    uploadedBy: (int) auth()->id(),
                    file: $file,
                    category: $this->caseUploadCategory ?: null,
                ),
            );
        } catch (Throwable $e) {
            if (DocumentUploadFailureHandler::handle(
                $e,
                'caseUploadFile',
                fn (string $message): mixed => $this->notifyError($message),
                fn (string $field, string $message): mixed => $this->addError($field, $message),
            )) {
                return;
            }

            throw $e;
        }

        $this->showDocumentUpload = false;
        $this->caseUploadFile = null;
        $this->caseUploadCategory = null;

        unset($this->case);

        $this->notifySuccess('Document uploaded successfully.');
        $this->dispatch('close-upload-case-document-modal');
        $this->dispatch('upload-case-document-succeeded');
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
            $url = app(InjuryDocumentService::class)->temporaryDownloadUrl($docId);

            return redirect()->away($url);
        } catch (InjuryDocumentFileNotFoundException) {
            $this->notifyError('File not found.');

            return null;
        }
    }

    public function confirmDeleteDocument(int $id): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            return;
        }

        $document = app(InjuryDocumentService::class)->findById($id);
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

        $document = app(InjuryDocumentService::class)
            ->findById((int) $this->deletingDocumentId);

        if (! $document instanceof InjuryDocument) {
            $this->deletingDocumentId = null;

            return;
        }

        abort_unless(
            (int) $document->injury_id === $this->caseId,
            403
        );

        $case = $this->case;
        if ($case === null || $this->patient === null) {
            abort(404);
        }

        $this->authorize('update', $case);

        DocumentFileUsageGuard::authorizeDeleteIfPresent(
            (string) $document->file_path,
            fn (string $ability, mixed $model): mixed => $this->authorize($ability, $model),
        );

        app(DeleteInjuryDocumentAction::class)->execute(
            documentId: (int) $this->deletingDocumentId,
            therapistProfileId: (int) (auth()->user()?->therapistProfile?->id ?? 0),
        );

        $this->deletingDocumentId = null;

        unset($this->case);

        $this->notifySuccess('Document deleted.');
    }
}
