<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Patient;

use App\Core\Support\EncryptedId;
use App\Domains\PatientPortal\Repositories\PatientPortalRepository;
use App\Domains\PatientPortal\Services\PatientPortalService;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Sessions\Services\PainProgressionService;
use App\Http\Controllers\Api\Patient\Concerns\ResolvesPatientPortalContext;
use App\Http\Support\Spa\SpaEncryptedId;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

final class PatientCaseShowController extends Controller
{
    use ResolvesPatientPortalContext;

    public function __invoke(
        Request $request,
        string $case,
        PatientPortalService $portal,
        PatientPortalRepository $repository,
        PainProgressionService $painProgression,
    ): JsonResponse {
        $viewerId = (int) $request->user()?->getAuthIdentifier();
        [$patient] = $this->resolveApprovedCase($case, $viewerId, $portal, $repository);

        $injury = $portal->findInjuryForPortalCaseDetail(SpaEncryptedId::decodeOrAbort($case));
        $detailPatient = $portal->findPatientForPortalDetail((int) $patient->id);
        $therapist = $detailPatient->therapist;
        $therapistName = trim(collect([$therapist?->first_name, $therapist?->last_name])->filter()->implode(' '));

        $sessions = $injury->workoutSessions
            ->map(static function (WorkoutSession $session): array {
                return [
                    'id' => EncryptedId::encode((int) $session->id),
                    'session_date' => $session->session_date?->format('Y-m-d'),
                    'duration_minutes' => $session->duration_minutes !== null
                        ? (int) $session->duration_minutes
                        : null,
                    'pain_level_before' => $session->pain_level_before !== null
                        ? (int) $session->pain_level_before
                        : null,
                    'pain_level_after' => $session->pain_level_after !== null
                        ? (int) $session->pain_level_after
                        : null,
                    'progression_evaluation' => $session->progression_evaluation !== null
                        ? (string) $session->progression_evaluation
                        : null,
                    'case_ordinal' => $session->getAttribute('case_ordinal') !== null
                        ? (int) $session->getAttribute('case_ordinal')
                        : null,
                    'exercise_count' => $session->relationLoaded('sessionExercises')
                        ? $session->sessionExercises->count()
                        : 0,
                ];
            })
            ->values()
            ->all();

        return response()->json([
            'data' => [
                'id' => EncryptedId::encode((int) $injury->id),
                'patient_id' => EncryptedId::encode((int) $patient->id),
                'title' => (string) ($injury->title ?: 'Case'),
                'status' => (string) ($injury->status ?? 'active'),
                'body_area' => $injury->body_area !== null ? (string) $injury->body_area : null,
                'severity' => $injury->severity !== null ? (string) $injury->severity : null,
                'injury_date' => $injury->injury_date?->format('Y-m-d'),
                'end_date' => $injury->end_date?->format('Y-m-d'),
                'diagnose' => $injury->diagnose !== null ? (string) $injury->diagnose : null,
                'session_count' => (int) ($injury->workout_sessions_count ?? $injury->workoutSessions->count()),
                'therapist' => [
                    'name' => $therapistName !== '' ? $therapistName : 'Therapist',
                ],
                'sessions' => $sessions,
                'pain_progression' => $painProgression->buildChartPayload($injury->workoutSessions),
            ],
        ]);
    }
}
