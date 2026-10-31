<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Actions\DeleteInjuryDocumentAction;
use App\Domains\Injuries\Actions\UploadInjuryDocumentFileAction;
use App\Domains\Injuries\DTO\UploadInjuryDocumentFileData;
use App\Domains\Injuries\Models\InjuryDocument;
use App\Domains\Injuries\Services\InjuryDocumentService;
use App\Domains\Injuries\Services\InjuryService;
use App\Domains\Injuries\Services\PhysioCaseSessionGuard;
use App\Domains\Patients\Services\PatientService;
use App\Http\Controllers\Api\Physio\Concerns\ResolvesPhysioCaseContext;
use App\Http\Support\Spa\SpaEncryptedId;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

final class PhysioCaseDocumentsController extends Controller
{
    use ResolvesPhysioCaseContext;

    public function index(
        Request $request,
        string $patient,
        string $case,
        PatientService $patients,
        InjuryService $injuries,
        InjuryDocumentService $documents,
    ): JsonResponse {
        $therapistId = (int) $request->user()?->getAuthIdentifier();
        $ownedPatient = $this->resolveOwnedPatient($patient, $therapistId, $patients);
        $injury = $this->resolveOwnedCase($ownedPatient, $case, $therapistId, $injuries);

        $rows = $documents->listForCase((int) $injury->id);

        return response()->json([
            'data' => $rows->map(static fn (InjuryDocument $doc): array => [
                'id' => EncryptedId::encode((int) $doc->id),
                'category' => $doc->category,
                'file_name' => $doc->file_name ?? 'Document',
                'created_at' => $doc->created_at?->toIso8601String(),
            ])->values()->all(),
        ]);
    }

    public function store(
        Request $request,
        string $patient,
        string $case,
        PatientService $patients,
        InjuryService $injuries,
        PhysioCaseSessionGuard $guard,
        UploadInjuryDocumentFileAction $upload,
    ): JsonResponse {
        $therapistId = (int) $request->user()?->getAuthIdentifier();
        $ownedPatient = $this->resolveOwnedPatient($patient, $therapistId, $patients);
        $injury = $this->resolveOwnedCase($ownedPatient, $case, $therapistId, $injuries);
        Gate::authorize('update', $injury);
        $this->assertCaseOpenForSpa($guard, $injury);

        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:20480'],
            'category' => ['nullable', 'string', 'max:100'],
        ]);

        $doc = $upload->execute(new UploadInjuryDocumentFileData(
            injuryId: (int) $injury->id,
            uploadedBy: $therapistId,
            file: $validated['file'],
            category: isset($validated['category']) ? trim((string) $validated['category']) : null,
        ));

        return response()->json([
            'data' => [
                'id' => EncryptedId::encode((int) $doc->id),
                'category' => $doc->category,
                'file_name' => $doc->file_name ?? 'Document',
            ],
        ], 201);
    }

    public function destroy(
        Request $request,
        string $patient,
        string $case,
        string $document,
        PatientService $patients,
        InjuryService $injuries,
        PhysioCaseSessionGuard $guard,
        DeleteInjuryDocumentAction $delete,
    ): JsonResponse {
        $therapistId = (int) $request->user()?->getAuthIdentifier();
        $ownedPatient = $this->resolveOwnedPatient($patient, $therapistId, $patients);
        $injury = $this->resolveOwnedCase($ownedPatient, $case, $therapistId, $injuries);
        Gate::authorize('update', $injury);
        $this->assertCaseOpenForSpa($guard, $injury);

        $documentId = SpaEncryptedId::decodeOrAbort($document);
        $doc = InjuryDocument::query()->find($documentId);
        abort_if($doc === null || (int) $doc->injury_id !== (int) $injury->id, 404);

        $profileId = (int) ($request->user()?->therapistProfile?->id ?? 0);
        abort_if($profileId === 0, 403);

        $delete->execute($documentId, $profileId);

        return response()->json(['ok' => true]);
    }
}
