<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Domains\Exercises\Actions\ListExerciseLibraryAction;
use App\Domains\Exercises\Actions\PinExerciseAction;
use App\Domains\Exercises\Actions\UnpinExerciseAction;
use App\Domains\Exercises\DTO\ExerciseLibraryQueryData;
use App\Domains\Exercises\DTO\ListExerciseLibraryData;
use App\Domains\Exercises\DTO\PinExerciseData;
use App\Domains\Exercises\DTO\UnpinExerciseData;
use App\Domains\Exercises\Enums\ExerciseApiPanel;
use App\Domains\Exercises\Models\Exercise;
use App\Http\Support\Spa\SpaEncryptedId;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

final class PhysioExerciseLibraryController extends Controller
{
    public function index(Request $request, ListExerciseLibraryAction $action): JsonResponse
    {
        Gate::authorize('viewAny', Exercise::class);

        $query = ExerciseLibraryQueryData::fromPhysioInput(
            $request->query(),
            page: (int) $request->query('page', 1),
            perPage: (int) $request->query('per_page', ExerciseLibraryQueryData::DEFAULT_PER_PAGE),
        );

        $payload = $action->execute(new ListExerciseLibraryData(
            panel: ExerciseApiPanel::Physio,
            query: $query,
            therapistUserId: (int) $request->user()->getAuthIdentifier(),
            includeStats: $request->boolean('with_stats', true),
        ));

        return response()->json($payload);
    }

    public function pin(string $exercise, Request $request, PinExerciseAction $action): JsonResponse
    {
        $id = SpaEncryptedId::decodeOrAbort($exercise);
        $model = Exercise::query()->findOrFail($id);
        Gate::authorize('view', $model);

        $action->execute(new PinExerciseData(
            exerciseId: $id,
            therapistUserId: (int) $request->user()->getAuthIdentifier(),
        ));

        return response()->json(['ok' => true]);
    }

    public function unpin(string $exercise, Request $request, UnpinExerciseAction $action): JsonResponse
    {
        $id = SpaEncryptedId::decodeOrAbort($exercise);
        $model = Exercise::query()->findOrFail($id);
        Gate::authorize('view', $model);

        $action->execute(new UnpinExerciseData(
            exerciseId: $id,
            therapistUserId: (int) $request->user()->getAuthIdentifier(),
        ));

        return response()->json(['ok' => true]);
    }
}
