<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Actions\DeleteInjuryDocumentAction;
use App\Domains\Injuries\Actions\UploadInjuryDocumentFileAction;
use App\Domains\Injuries\DTO\UploadInjuryDocumentFileData;
use App\Domains\Injuries\Exceptions\InjuryDocumentFileNotFoundException;
use App\Domains\Injuries\Exceptions\InvalidCaseStateException;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Models\InjuryDocument;
use App\Domains\Injuries\Services\InjuryDocumentService;
use App\Domains\Injuries\Services\InjuryService;
use App\Domains\Injuries\Services\PhysioCaseSessionGuard;
use App\Domains\Patients\Services\PatientService;
use App\Domains\Storage\Models\FileUsage;
use App\Filament\Support\DocumentFileUsageGuard;
use App\Filament\Support\DocumentTablePreview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Physio case documents (F12). The same upload and delete actions the Livewire page calls.
 * Field names stay caseUploadFile / caseUploadCategory so a 422 matches the Blade form.
 */
final class PhysioCaseDocumentsController
{
    public function __construct(
        private readonly PatientService $patients,
        private readonly InjuryService $injuries,
        private readonly PhysioCaseSessionGuard $guard,
        private readonly InjuryDocumentService $documents,
        private readonly UploadInjuryDocumentFileAction $upload,
        private readonly DeleteInjuryDocumentAction $delete,
    ) {}

    public function show(string $patient, string $case): JsonResponse
    {
        return response()->json($this->payload($this->case($patient, $case)));
    }

    public function store(Request $request, string $patient, string $case): JsonResponse
    {
        $record = $this->case($patient, $case, update: true);
        $this->assertOpen($record);
        abort_unless(auth()->user()?->can('create', FileUsage::class) ?? false, 403);

        if ($request->input('caseUploadCategory') === '') {
            $request->merge(['caseUploadCategory' => null]);
        }

        $request->validate([
            'caseUploadFile' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:20480'],
            'caseUploadCategory' => ['nullable', 'string', 'max:100'],
        ]);

        $file = $request->file('caseUploadFile');
        abort_if($file === null, 422);

        $this->upload->execute(new UploadInjuryDocumentFileData(
            injuryId: (int) $record->id,
            uploadedBy: (int) auth()->id(),
            file: $file,
            category: $request->input('caseUploadCategory'),
        ));

        $record->unsetRelation('documents');

        return response()->json($this->payload($record));
    }

    public function destroy(string $patient, string $case, string $document): JsonResponse
    {
        $record = $this->case($patient, $case, update: true);
        $this->assertOpen($record);
        $row = $this->document($record, $document);

        DocumentFileUsageGuard::authorizeDeleteIfPresent(
            (string) $row->file_path,
            function (string $ability, mixed $model): void {
                abort_unless(auth()->user()?->can($ability, $model) ?? false, 403);
            },
        );

        $profileId = (int) (auth()->user()?->therapistProfile?->id ?? 0);
        abort_if($profileId === 0, 403);

        try {
            $this->delete->execute((int) $row->id, $profileId);
        } catch (InvalidCaseStateException $exception) {
            throw ValidationException::withMessages(['case' => $exception->getMessage()]);
        }

        $record->unsetRelation('documents');

        return response()->json($this->payload($record));
    }

    public function download(string $patient, string $case, string $document): JsonResponse
    {
        $record = $this->case($patient, $case);
        $row = $this->document($record, $document);

        try {
            $url = $this->documents->temporaryDownloadUrl((int) $row->id);
        } catch (InjuryDocumentFileNotFoundException) {
            abort(404);
        }

        return response()->json(['url' => $url]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Injury $case): array
    {
        $case->loadMissing('documents');

        return [
            'patient_id' => EncryptedId::encode((int) $case->patient?->id),
            'case_id' => EncryptedId::encode((int) $case->id),
            'title' => (string) ($case->title ?? ''),
            'closed' => $this->guard->isCaseClosed($case),
            'documents' => $case->documents->map(function (InjuryDocument $document): array {
                $name = (string) ($document->file_name ?? '');
                $category = $document->category;
                $extension = (string) ($document->file_type ?: pathinfo($name, PATHINFO_EXTENSION));

                return [
                    'id' => EncryptedId::encode((int) $document->id),
                    'file_name' => $name !== '' ? $name : 'Document',
                    'file_name_preview' => DocumentTablePreview::fileName($name),
                    'file_name_truncated' => DocumentTablePreview::isFileNameTruncated($name),
                    'category' => filled($category) ? (string) $category : null,
                    'category_preview' => filled($category) ? DocumentTablePreview::category((string) $category) : null,
                    'category_truncated' => DocumentTablePreview::isCategoryTruncated(is_string($category) ? $category : null),
                    'file_type' => $extension !== '' ? strtoupper($extension) : '—',
                    'size' => $document->displayFileSize(),
                    'date' => $document->created_at?->format('M d, Y') ?? '',
                ];
            })->values()->all(),
        ];
    }

    private function case(string $patient, string $case, bool $update = false): Injury
    {
        $patientId = EncryptedId::decode($patient);
        $caseId = EncryptedId::decode($case);
        $therapistId = (int) auth()->id();
        $this->guard->authorizePatientOwnership($patientId, $therapistId);

        $record = $this->patients->findForTherapist($patientId, $therapistId);
        abort_if($record === null, 404);
        $record->loadMissing('user');
        abort_unless(auth()->user()?->can($update ? 'update' : 'view', $record) ?? false, 403);
        $this->guard->authorizeCaseBelongsToPatient($caseId, (int) $record->user_id);

        $injury = $this->injuries->findForPatient($caseId, (int) $record->user_id);
        abort_if($injury === null, 404);
        abort_unless((int) $injury->therapist_id === $therapistId, 403);
        abort_unless(auth()->user()?->can($update ? 'update' : 'view', $injury) ?? false, 403);
        $injury->setRelation('patient', $record);

        return $injury;
    }

    private function document(Injury $case, string $encrypted): InjuryDocument
    {
        $document = InjuryDocument::query()->find(EncryptedId::decode($encrypted));
        abort_if($document === null, 404);
        abort_unless((int) $document->injury_id === (int) $case->id, 403);

        return $document;
    }

    private function assertOpen(Injury $case): void
    {
        try {
            $this->guard->assertCaseOpen($case);
        } catch (InvalidCaseStateException $exception) {
            throw ValidationException::withMessages(['case' => $exception->getMessage()]);
        }
    }
}
