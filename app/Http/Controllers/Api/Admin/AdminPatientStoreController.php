<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Domains\Patients\Actions\Admin\AdminCreatePatientAction;
use App\Domains\Patients\Exceptions\PatientContactRequiredException;
use App\Domains\Patients\Exceptions\PatientLimitExceededException;
use App\Domains\Patients\Exceptions\PatientPracticeSettingRequiredException;
use App\Domains\Patients\Models\Patient;
use App\Http\Requests\Api\StoreAdminPatientRequest;
use App\Http\Resources\Api\Admin\AdminPatientListItemResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Thin React Batch C create: authorize → DTO → AdminCreatePatientAction.
 */
final class AdminPatientStoreController extends Controller
{
    public function __invoke(
        StoreAdminPatientRequest $request,
        AdminCreatePatientAction $createPatientAction,
    ): JsonResponse {
        Gate::authorize('create', Patient::class);

        try {
            $patientUser = $createPatientAction->execute($request->toDto());
        } catch (PatientPracticeSettingRequiredException $exception) {
            throw ValidationException::withMessages([
                'is_clinic_patient' => [$exception->getMessage()],
            ]);
        } catch (PatientContactRequiredException) {
            throw ValidationException::withMessages([
                'phone' => ['Add the patient\'s phone number.'],
            ]);
        } catch (PatientLimitExceededException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], 422);
        }

        $patientUser->loadMissing([
            'patients' => fn ($q) => $q->withoutGlobalScopes()->with('therapist.therapistProfile'),
        ]);

        return response()->json([
            'data' => (new AdminPatientListItemResource($patientUser))->resolve(),
        ], 201);
    }
}
