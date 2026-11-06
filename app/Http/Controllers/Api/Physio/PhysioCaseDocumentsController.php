<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Spa\DocumentFileUsageGuard;
use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Actions\DeleteInjuryDocumentAction;
use App\Domains\Injuries\Actions\UploadInjuryDocumentFileAction;
use App\Domains\Injuries\DTO\UploadInjuryDocumentFileData;
use App\Domains\Injuries\Exceptions\InjuryDocumentFileNotFoundException;
use App\Domains\Injuries\Exceptions\InvalidCaseStateException;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Models\InjuryDocument;
use App\Domains\Injuries\Requests\UpdateCaseRules;
use App\Domains\Injuries\Services\InjuryDocumentService;
use App\Domains\Injuries\Services\PhysioCaseSessionGuard;
use App\Domains\Storage\Models\FileUsage;
use App\Http\Controllers\Api\Physio\Support\PhysioRecords;
use App\Http\Resources\Physio\Cases\CaseDocumentsResource;
use App\Http\Resources\Physio\Cases\DocumentUrlResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Physio case documents (F12). Uses the domain upload and delete actions.
 * Field names stay caseUploadFile / caseUploadCategory so a 422 matches the upload form.
 * Upload and delete answer with the refreshed document list, which the page shows as it is.
 */
final class PhysioCaseDocumentsController
{
    public function __construct(
        private readonly PhysioRecords $records,
        private readonly PhysioCaseSessionGuard $guard,
        private readonly InjuryDocumentService $documents,
        private readonly UploadInjuryDocumentFileAction $upload,
        private readonly DeleteInjuryDocumentAction $delete,
    ) {}

    public function show(string $patient, string $case): JsonResponse
    {
        return $this->list($this->records->case($patient, $case))->response();
    }

    public function store(Request $request, string $patient, string $case): JsonResponse
    {
        $record = $this->records->case($patient, $case, 'update');
        $this->assertOpen($record);
        abort_unless(auth()->user()?->can('create', FileUsage::class) ?? false, 403);

        if ($request->input('caseUploadCategory') === '') {
            $request->merge(['caseUploadCategory' => null]);
        }

        $request->validate(UpdateCaseRules::documentUploadRules());

        $file = $request->file('caseUploadFile');
        abort_if($file === null, 422);

        $this->upload->execute(new UploadInjuryDocumentFileData(
            injuryId: (int) $record->id,
            uploadedBy: (int) auth()->id(),
            file: $file,
            category: $request->input('caseUploadCategory'),
        ));

        $record->unsetRelation('documents');

        return $this->list($record)->response();
    }

    public function destroy(string $patient, string $case, string $document): JsonResponse
    {
        $record = $this->records->case($patient, $case, 'update');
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

        return $this->list($record)->response();
    }

    public function download(string $patient, string $case, string $document): JsonResponse
    {
        $record = $this->records->case($patient, $case);
        $row = $this->document($record, $document);

        try {
            $url = $this->documents->temporaryDownloadUrl((int) $row->id);
        } catch (InjuryDocumentFileNotFoundException) {
            abort(404);
        }

        return (new DocumentUrlResource($url))->response();
    }

    private function list(Injury $case): CaseDocumentsResource
    {
        $case->loadMissing('documents');

        return new CaseDocumentsResource($case, $this->guard->isCaseClosed($case));
    }

    private function document(Injury $case, string $encrypted): InjuryDocument
    {
        $document = $this->documents->findById(EncryptedId::decode($encrypted));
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
