<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Exercises\Actions\AssertExerciseAssignableAction;
use App\Domains\Exercises\Exceptions\ExerciseNotAssignableException;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Repositories\ExerciseRepository;
use App\Domains\Injuries\Services\InjuryService;
use App\Domains\Injuries\Services\PhysioCaseSessionGuard;
use App\Domains\Patients\Services\PatientService;
use App\Domains\Sessions\DTO\AddExerciseToSessionData;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Services\SessionExerciseService;
use App\Domains\Sessions\Services\SessionService;
use App\Http\Controllers\Api\Physio\Concerns\ResolvesPhysioCaseContext;
use App\Http\Support\Spa\SpaEncryptedId;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use App\Domains\Sessions\Enums\ExerciseSide;
use App\Domains\Sessions\Exceptions\InvalidSessionExerciseException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class PhysioSessionExercisesController extends Controller
{
    use ResolvesPhysioCaseContext;

    public function index(
        Request $request,
        string $patient,
        string $case,
        string $session,
        PatientService $patients,
        InjuryService $injuries,
        SessionService $sessions,
        PhysioCaseSessionGuard $guard,
        SessionExerciseService $exercises,
    ): JsonResponse {
        $therapistId = (int) $request->user()?->getAuthIdentifier();
        $ownedPatient = $this->resolveOwnedPatient($patient, $therapistId, $patients);
        $injury = $this->resolveOwnedCase($ownedPatient, $case, $therapistId, $injuries);
        $model = $this->resolveOwnedSession($injury, $session, $sessions, $guard);

        $rows = $exercises->listForSession((int) $model->id);

        return response()->json([
            'data' => $rows->map(fn (SessionExercise $row): array => $this->mapExercise($row))->values()->all(),
        ]);
    }

    public function store(
        Request $request,
        string $patient,
        string $case,
        string $session,
        PatientService $patients,
        InjuryService $injuries,
        SessionService $sessions,
        PhysioCaseSessionGuard $guard,
        SessionExerciseService $exercises,
        AssertExerciseAssignableAction $assertAssignable,
    ): JsonResponse {
        $therapistId = (int) $request->user()?->getAuthIdentifier();
        $ownedPatient = $this->resolveOwnedPatient($patient, $therapistId, $patients);
        $injury = $this->resolveOwnedCase($ownedPatient, $case, $therapistId, $injuries);
        $model = $this->resolveOwnedSession($injury, $session, $sessions, $guard);
        Gate::authorize('update', $model);
        $this->assertCaseOpenForSpa($guard, $injury);

        $validated = $request->validate($this->rules());
        $exerciseId = SpaEncryptedId::decodeOrAbort((string) $validated['exercise_id']);

        try {
            $assertAssignable->execute($therapistId, $exerciseId);
        } catch (ExerciseNotAssignableException $exception) {
            throw ValidationException::withMessages([
                'exercise_id' => [$exception->getMessage()],
            ]);
        }

        try {
            $row = $exercises->add(new AddExerciseToSessionData(
                sessionId: (int) $model->id,
                exerciseId: $exerciseId,
                sets: isset($validated['sets']) ? (int) $validated['sets'] : null,
                reps: isset($validated['reps']) ? (int) $validated['reps'] : null,
                weight: isset($validated['weight']) ? (float) $validated['weight'] : null,
                durationSeconds: isset($validated['duration_seconds']) ? (int) $validated['duration_seconds'] : null,
                equipment: $validated['equipment'] ?? null,
                notes: $validated['notes'] ?? null,
                timesPerDay: isset($validated['times_per_day']) ? (int) $validated['times_per_day'] : null,
                daysPerWeek: isset($validated['days_per_week']) ? (int) $validated['days_per_week'] : null,
                side: $validated['side'] ?? null,
            ));
        } catch (InvalidSessionExerciseException $exception) {
            throw ValidationException::withMessages([
                'exercise_id' => [$exception->getMessage()],
            ]);
        }

        $row->loadMissing('exercise');

        return response()->json(['data' => $this->mapExercise($row)], 201);
    }

    public function destroy(
        Request $request,
        string $patient,
        string $case,
        string $session,
        string $assignment,
        PatientService $patients,
        InjuryService $injuries,
        SessionService $sessions,
        PhysioCaseSessionGuard $guard,
        SessionExerciseService $exercises,
    ): JsonResponse {
        $therapistId = (int) $request->user()?->getAuthIdentifier();
        $ownedPatient = $this->resolveOwnedPatient($patient, $therapistId, $patients);
        $injury = $this->resolveOwnedCase($ownedPatient, $case, $therapistId, $injuries);
        $model = $this->resolveOwnedSession($injury, $session, $sessions, $guard);
        Gate::authorize('update', $model);
        $this->assertCaseOpenForSpa($guard, $injury);

        $assignmentId = SpaEncryptedId::decodeOrAbort($assignment);
        $row = $exercises->findById($assignmentId);
        abort_if($row === null || (int) $row->session_id !== (int) $model->id, 404);

        $exercises->remove($row);

        return response()->json(['ok' => true]);
    }

    public function picker(
        Request $request,
        ExerciseRepository $repository,
    ): JsonResponse {
        Gate::authorize('viewAny', Exercise::class);

        $therapistId = (int) $request->user()?->getAuthIdentifier();
        $search = trim((string) $request->query('search', ''));

        $rows = $repository->paginateOrSearchForPhysioSessionPicker(
            $therapistId,
            $search,
            40,
            '',
            '',
            [],
        );

        return response()->json([
            'data' => $rows->map(static fn ($exercise): array => [
                'id' => EncryptedId::encode((int) $exercise->id),
                'name' => (string) $exercise->name,
                'body_area' => $exercise->body_area,
            ])->values()->all(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(): array
    {
        return [
            'exercise_id' => ['required', 'string'],
            'sets' => ['nullable', 'integer', 'min:1', 'max:20'],
            'reps' => ['nullable', 'integer', 'min:1', 'max:500'],
            'weight' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'duration_seconds' => ['nullable', 'integer', 'min:1', 'max:86400'],
            'times_per_day' => ['nullable', 'integer', 'min:1', 'max:10'],
            'days_per_week' => ['nullable', 'integer', 'min:1', 'max:7'],
            'side' => ['nullable', 'string', Rule::in(['left', 'right', 'both', 'each_side'])],
            'equipment' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mapExercise(SessionExercise $row): array
    {
        $side = $row->side;

        return [
            'id' => EncryptedId::encode((int) $row->id),
            'exercise_id' => EncryptedId::encode((int) $row->exercise_id),
            'name' => (string) ($row->exercise?->name ?? 'Exercise'),
            'sets' => $row->sets !== null ? (int) $row->sets : null,
            'reps' => $row->reps !== null ? (int) $row->reps : null,
            'weight' => $row->weight !== null ? (float) $row->weight : null,
            'duration_seconds' => $row->duration_seconds !== null ? (int) $row->duration_seconds : null,
            'times_per_day' => $row->times_per_day !== null ? (int) $row->times_per_day : null,
            'days_per_week' => $row->days_per_week !== null ? (int) $row->days_per_week : null,
            'side' => $side instanceof ExerciseSide ? $side->value : ($side !== null ? (string) $side : null),
            'equipment' => $row->eequipment,
            'notes' => $row->notes,
        ];
    }
}
