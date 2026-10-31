<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Domains\Injuries\Services\InjuryService;
use App\Domains\Injuries\Services\PhysioCaseSessionGuard;
use App\Domains\Patients\Services\PatientService;
use App\Domains\Sessions\DTO\CreateSessionData;
use App\Domains\Sessions\DTO\UpdateSessionData;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Sessions\Services\SessionService;
use App\Domains\Sessions\Support\SessionProgressionEvaluations;
use App\Domains\Finance\Services\TransactionService;
use App\Http\Controllers\Api\Physio\Concerns\ResolvesPhysioCaseContext;
use App\Http\Resources\Api\Physio\PhysioSessionDetailResource;
use App\Http\Resources\Api\Physio\PhysioSessionListItemResource;
use App\Http\Support\Spa\SpaEncryptedId;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class PhysioCaseSessionsController extends Controller
{
    use ResolvesPhysioCaseContext;

    public function index(
        Request $request,
        string $patient,
        string $case,
        PatientService $patients,
        InjuryService $injuries,
        SessionService $sessions,
    ): JsonResponse {
        $therapistId = (int) $request->user()?->getAuthIdentifier();
        $ownedPatient = $this->resolveOwnedPatient($patient, $therapistId, $patients);
        $injury = $this->resolveOwnedCase($ownedPatient, $case, $therapistId, $injuries);

        $rows = $sessions->listForCase((int) $injury->id);

        return response()->json([
            'data' => PhysioSessionListItemResource::collection($rows)->resolve(),
        ]);
    }

    public function store(
        Request $request,
        string $patient,
        string $case,
        PatientService $patients,
        InjuryService $injuries,
        SessionService $sessions,
        PhysioCaseSessionGuard $guard,
    ): JsonResponse {
        $therapistId = (int) $request->user()?->getAuthIdentifier();
        $ownedPatient = $this->resolveOwnedPatient($patient, $therapistId, $patients);
        $injury = $this->resolveOwnedCase($ownedPatient, $case, $therapistId, $injuries);
        Gate::authorize('update', $injury);
        Gate::authorize('create', WorkoutSession::class);
        $this->assertCaseOpenForSpa($guard, $injury);

        $validated = $request->validate($this->sessionRules());

        $session = $sessions->createForCase(new CreateSessionData(
            injuryId: (int) $injury->id,
            therapistId: $therapistId,
            sessionDate: (string) $validated['session_date'],
            durationMinutes: isset($validated['duration_minutes']) ? (int) $validated['duration_minutes'] : null,
            painLevelBefore: isset($validated['pain_level_before']) ? (int) $validated['pain_level_before'] : null,
            painLevelAfter: isset($validated['pain_level_after']) ? (int) $validated['pain_level_after'] : null,
            progressionEvaluation: $validated['progression_evaluation'] ?? null,
            notes: $validated['notes'] ?? null,
            feedback: $validated['feedback'] ?? null,
            treatment: null,
        ));

        return response()->json([
            'data' => (new PhysioSessionDetailResource($session))->resolve(),
        ], 201);
    }

    public function show(
        Request $request,
        string $patient,
        string $case,
        string $session,
        PatientService $patients,
        InjuryService $injuries,
        SessionService $sessions,
        PhysioCaseSessionGuard $guard,
        TransactionService $transactions,
    ): JsonResponse {
        $therapistId = (int) $request->user()?->getAuthIdentifier();
        $ownedPatient = $this->resolveOwnedPatient($patient, $therapistId, $patients);
        $injury = $this->resolveOwnedCase($ownedPatient, $case, $therapistId, $injuries);
        $model = $this->resolveOwnedSession($injury, $session, $sessions, $guard);

        $sessionDate = $model->session_date?->format('Y-m-d') ?? (string) $model->session_date;
        $payment = $transactions->sumSessionPayments(
            $therapistId,
            (int) $ownedPatient->id,
            $sessionDate,
        );

        return response()->json([
            'data' => (new PhysioSessionDetailResource($model, $payment))->resolve(),
        ]);
    }

    public function update(
        Request $request,
        string $patient,
        string $case,
        string $session,
        PatientService $patients,
        InjuryService $injuries,
        SessionService $sessions,
        PhysioCaseSessionGuard $guard,
    ): JsonResponse {
        $therapistId = (int) $request->user()?->getAuthIdentifier();
        $ownedPatient = $this->resolveOwnedPatient($patient, $therapistId, $patients);
        $injury = $this->resolveOwnedCase($ownedPatient, $case, $therapistId, $injuries);
        $model = $this->resolveOwnedSession($injury, $session, $sessions, $guard);
        Gate::authorize('update', $model);
        $this->assertCaseOpenForSpa($guard, $injury);

        $validated = $request->validate($this->sessionRules(withTreatment: true));

        $updated = $sessions->updateSession($model, new UpdateSessionData(
            sessionDate: (string) $validated['session_date'],
            durationMinutes: isset($validated['duration_minutes']) ? (int) $validated['duration_minutes'] : null,
            painLevelBefore: isset($validated['pain_level_before']) ? (int) $validated['pain_level_before'] : null,
            painLevelAfter: isset($validated['pain_level_after']) ? (int) $validated['pain_level_after'] : null,
            progressionEvaluation: $validated['progression_evaluation'] ?? null,
            notes: $validated['notes'] ?? null,
            feedback: $validated['feedback'] ?? null,
            treatment: $validated['treatment'] ?? null,
        ));

        return response()->json([
            'data' => (new PhysioSessionDetailResource($updated))->resolve(),
        ]);
    }

    public function destroy(
        Request $request,
        string $patient,
        string $case,
        string $session,
        PatientService $patients,
        InjuryService $injuries,
        SessionService $sessions,
        PhysioCaseSessionGuard $guard,
    ): JsonResponse {
        $therapistId = (int) $request->user()?->getAuthIdentifier();
        $ownedPatient = $this->resolveOwnedPatient($patient, $therapistId, $patients);
        $injury = $this->resolveOwnedCase($ownedPatient, $case, $therapistId, $injuries);
        $model = $this->resolveOwnedSession($injury, $session, $sessions, $guard);
        Gate::authorize('delete', $model);
        $this->assertCaseOpenForSpa($guard, $injury);

        $request->validate(['confirm' => ['required', 'in:DELETE']]);
        $sessions->deleteSession($model);

        return response()->json(['ok' => true]);
    }

    public function updateTreatment(
        Request $request,
        string $patient,
        string $case,
        string $session,
        PatientService $patients,
        InjuryService $injuries,
        SessionService $sessions,
        PhysioCaseSessionGuard $guard,
    ): JsonResponse {
        $therapistId = (int) $request->user()?->getAuthIdentifier();
        $ownedPatient = $this->resolveOwnedPatient($patient, $therapistId, $patients);
        $injury = $this->resolveOwnedCase($ownedPatient, $case, $therapistId, $injuries);
        $model = $this->resolveOwnedSession($injury, $session, $sessions, $guard);
        Gate::authorize('update', $model);
        $this->assertCaseOpenForSpa($guard, $injury);

        $validated = $request->validate([
            'treatment' => ['nullable', 'string', 'max:5000'],
        ]);

        $updated = $sessions->updateSession($model, new UpdateSessionData(
            sessionDate: $model->session_date?->format('Y-m-d') ?? (string) $model->session_date,
            durationMinutes: $model->duration_minutes !== null ? (int) $model->duration_minutes : null,
            painLevelBefore: $model->pain_level_before !== null ? (int) $model->pain_level_before : null,
            painLevelAfter: $model->pain_level_after !== null ? (int) $model->pain_level_after : null,
            progressionEvaluation: $model->progression_evaluation,
            notes: $model->notes,
            feedback: $model->feedback,
            treatment: $validated['treatment'] ?? null,
        ));

        return response()->json([
            'data' => (new PhysioSessionDetailResource($updated))->resolve(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function sessionRules(bool $withTreatment = false): array
    {
        $rules = [
            'session_date' => ['required', 'date_format:Y-m-d'],
            'duration_minutes' => ['nullable', 'integer', 'min:1', 'max:480'],
            'pain_level_before' => ['nullable', 'integer', 'min:0', 'max:10'],
            'pain_level_after' => ['nullable', 'integer', 'min:0', 'max:10'],
            'progression_evaluation' => ['nullable', 'string', Rule::in(SessionProgressionEvaluations::values())],
            'notes' => ['nullable', 'string', 'max:5000'],
            'feedback' => ['nullable', 'string', 'max:5000'],
        ];

        if ($withTreatment) {
            $rules['treatment'] = ['nullable', 'string', 'max:5000'];
        }

        return $rules;
    }
}
