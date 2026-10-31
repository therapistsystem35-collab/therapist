<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Actions\Patient\PinPatientAction;
use App\Domains\Patients\Actions\Patient\ReorderPinnedPatientsAction;
use App\Domains\Patients\Actions\Patient\UnpinPatientAction;
use App\Domains\Patients\DTO\Patient\PinPatientData;
use App\Domains\Patients\DTO\Patient\ReorderPinnedPatientsData;
use App\Domains\Patients\DTO\Patient\UnpinPatientData;
use App\Domains\Patients\Models\Patient;
use App\Http\Support\Spa\SpaEncryptedId;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

final class PhysioPatientPinController extends Controller
{
    public function pin(string $patient, Request $request, PinPatientAction $action): JsonResponse
    {
        $model = Patient::query()->findOrFail(SpaEncryptedId::decodeOrAbort($patient));
        Gate::authorize('update', $model);

        $updated = $action->execute(new PinPatientData(
            patientId: (int) $model->id,
            therapistUserId: (int) $request->user()->getAuthIdentifier(),
        ));

        return response()->json([
            'data' => [
                'id' => EncryptedId::encode((int) $updated->id),
                'is_pinned' => true,
            ],
        ]);
    }

    public function unpin(string $patient, Request $request, UnpinPatientAction $action): JsonResponse
    {
        $model = Patient::query()->findOrFail(SpaEncryptedId::decodeOrAbort($patient));
        Gate::authorize('update', $model);

        $updated = $action->execute(new UnpinPatientData(
            patientId: (int) $model->id,
            therapistUserId: (int) $request->user()->getAuthIdentifier(),
        ));

        return response()->json([
            'data' => [
                'id' => EncryptedId::encode((int) $updated->id),
                'is_pinned' => false,
            ],
        ]);
    }

    public function reorder(Request $request, ReorderPinnedPatientsAction $action): JsonResponse
    {
        Gate::authorize('create', Patient::class);

        $validated = $request->validate([
            'patient_ids' => ['required', 'array', 'min:1'],
            'patient_ids.*' => ['required', 'string'],
        ]);

        $ids = array_map(
            static fn (string $enc): int => SpaEncryptedId::decodeOrAbort($enc),
            $validated['patient_ids'],
        );

        $action->execute(new ReorderPinnedPatientsData(
            therapistUserId: (int) $request->user()->getAuthIdentifier(),
            orderedPatientIds: $ids,
        ));

        return response()->json(['ok' => true]);
    }
}
