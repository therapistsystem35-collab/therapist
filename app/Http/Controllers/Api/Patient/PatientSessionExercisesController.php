<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Patient;

use App\Core\Support\EncryptedId;
use App\Domains\Exercises\Services\ExerciseDocumentService;
use App\Domains\PatientPortal\Repositories\PatientPortalRepository;
use App\Domains\PatientPortal\Services\PatientPortalService;
use App\Domains\Sessions\Models\SessionExercise;
use App\Http\Controllers\Api\Patient\Concerns\ResolvesPatientPortalContext;
use App\Http\Support\Spa\SpaEncryptedId;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

final class PatientSessionExercisesController extends Controller
{
    use ResolvesPatientPortalContext;

    public function __invoke(
        Request $request,
        string $case,
        string $session,
        PatientPortalService $portal,
        PatientPortalRepository $repository,
        ExerciseDocumentService $documents,
    ): JsonResponse {
        $viewerId = (int) $request->user()?->getAuthIdentifier();
        [$patient, $injury] = $this->resolveApprovedCase($case, $viewerId, $portal, $repository);

        $sessionId = SpaEncryptedId::decodeOrAbort($session);
        $model = $portal->findSessionForPortalExercisesModal($sessionId, (int) $injury->id);
        abort_if($model === null, 404);

        $rows = $model->sessionExercises
            ->map(function (SessionExercise $assignment) use ($documents, $viewerId, $patient, $injury): array {
                $exercise = $assignment->exercise;
                $docs = $exercise?->documents
                    ?->map(function ($document) use ($documents, $viewerId, $patient, $injury): array {
                        return [
                            'id' => EncryptedId::encode((int) $document->id),
                            'file_name' => (string) ($document->original_name ?? $document->file_name ?? 'Document'),
                            'url' => $documents->temporaryUrlForPatient(
                                documentId: (int) $document->id,
                                authenticatedUserId: $viewerId,
                                patientId: (int) $patient->id,
                                injuryId: (int) $injury->id,
                                download: true,
                            ),
                        ];
                    })
                    ->values()
                    ->all() ?? [];

                return [
                    'id' => EncryptedId::encode((int) $assignment->id),
                    'name' => (string) ($exercise?->name ?? 'Exercise'),
                    'sets' => $assignment->sets !== null ? (int) $assignment->sets : null,
                    'reps' => $assignment->reps !== null ? (int) $assignment->reps : null,
                    'weight' => $assignment->weight !== null ? (float) $assignment->weight : null,
                    'duration_seconds' => $assignment->duration_seconds !== null
                        ? (int) $assignment->duration_seconds
                        : null,
                    'times_per_day' => $assignment->times_per_day !== null
                        ? (int) $assignment->times_per_day
                        : null,
                    'days_per_week' => $assignment->days_per_week !== null
                        ? (int) $assignment->days_per_week
                        : null,
                    'side' => $assignment->side instanceof \BackedEnum
                        ? $assignment->side->value
                        : ($assignment->side !== null ? (string) $assignment->side : null),
                    'notes' => $assignment->notes !== null ? (string) $assignment->notes : null,
                    'documents' => $docs,
                ];
            })
            ->values()
            ->all();

        return response()->json([
            'data' => [
                'session_id' => EncryptedId::encode((int) $model->id),
                'session_date' => $model->session_date?->format('Y-m-d'),
                'exercises' => $rows,
            ],
        ]);
    }
}
