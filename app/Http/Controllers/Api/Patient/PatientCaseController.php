<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Patient;

use App\Core\Support\EncryptedId;
use App\Domains\Exercises\Services\ExerciseDocumentService;
use App\Domains\Finance\Services\TransactionService;
use App\Domains\PatientPortal\Requests\PatientPortalRules;
use App\Domains\PatientPortal\Services\PatientPortalService;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Sessions\Services\PainProgressionService;
use App\Http\Controllers\Api\Patient\Support\PatientRecords;
use App\Http\Data\Patient\Portal\PatientCaseDetailData;
use App\Http\Data\Patient\Portal\PatientSessionExercisesData;
use App\Http\Data\Shared\DocumentUrlData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * Patient case detail.
 */
final class PatientCaseController
{
    public function __construct(
        private readonly PatientRecords $records,
        private readonly PatientPortalService $portal,
    ) {}

    public function show(string $injury, TransactionService $transactions, PainProgressionService $pain): JsonResponse
    {
        [$record, $relationship] = $this->records->case(PatientRecords::viewer(), $injury);
        $loaded = $this->portal->findInjuryForPortalCaseDetail((int) $record->id);
        $relationship = $this->portal->findPatientForPortalDetail((int) $relationship->id);

        $dates = $loaded->workoutSessions
            ->map(static fn (WorkoutSession $session): ?string => $session->session_date?->format('Y-m-d'))
            ->filter()
            ->unique()
            ->values();
        $paid = $dates->isEmpty() || (int) $relationship->therapist_id <= 0
            ? []
            : $transactions->sessionPaymentPaidFlagsByDates((int) $relationship->therapist_id, (int) $relationship->id, $dates->all());

        return new JsonResponse(['data' => PatientCaseDetailData::forCase(
            $loaded,
            $relationship,
            $paid,
            $pain->buildChartPayload($loaded->workoutSessions),
        )]);
    }

    public function exercises(string $injury, string $session): JsonResponse
    {
        [$record] = $this->records->case(PatientRecords::viewer(), $injury);
        $loaded = $this->portal->findInjuryForPortalCaseDetail((int) $record->id);
        $sessionId = EncryptedId::decode($session);

        $belongs = $loaded->workoutSessions->contains(static fn (WorkoutSession $row): bool => (int) $row->id === $sessionId);
        abort_unless($belongs, 404);

        $found = $this->portal->findSessionForPortalExercisesModal($sessionId, (int) $record->id);
        abort_unless($found instanceof WorkoutSession, 404);

        return new JsonResponse(['data' => PatientSessionExercisesData::forSession($found)]);
    }

    public function documentUrl(Request $request, string $injury, string $document, ExerciseDocumentService $documents): JsonResponse
    {
        $viewer = PatientRecords::viewer();
        [$record, $relationship] = $this->records->case($viewer, $injury);
        $validated = $request->validate(PatientPortalRules::documentUrl());

        try {
            $url = $documents->temporaryUrlForPatient(
                documentId: EncryptedId::decode($document),
                authenticatedUserId: (int) $viewer->id,
                patientId: (int) $relationship->id,
                injuryId: (int) $record->id,
                download: (bool) $validated['download'],
            );
        } catch (InvalidArgumentException $exception) {
            abort(str_contains($exception->getMessage(), 'not authorized') ? 403 : 404);
        }

        return new JsonResponse(['data' => new DocumentUrlData($url)]);
    }
}
