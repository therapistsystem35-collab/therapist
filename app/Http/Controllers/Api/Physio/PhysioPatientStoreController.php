<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Domains\Patients\Actions\Patient\CreatePatientAction;
use App\Domains\Patients\Exceptions\PatientContactRequiredException;
use App\Domains\Patients\Exceptions\PatientLimitExceededException;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Exceptions\PatientPracticeSettingRequiredException;
use App\Http\Requests\Api\StorePhysioPatientRequest;
use App\Http\Resources\Api\Physio\PhysioPatientListItemResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Thin React Batch C create: authorize → DTO → CreatePatientAction.
 */
final class PhysioPatientStoreController extends Controller
{
    public function __invoke(
        StorePhysioPatientRequest $request,
        CreatePatientAction $createPatientAction,
    ): JsonResponse {
        Gate::authorize('create', Patient::class);

        $therapistUserId = (int) $request->user()?->getAuthIdentifier();

        try {
            $patient = $createPatientAction->execute(
                $request->toDto($therapistUserId),
                $therapistUserId,
                null,
            );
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
        } catch (\RuntimeException $exception) {
            $message = $exception->getMessage();

            if ($message === 'This email address is already registered.') {
                throw ValidationException::withMessages([
                    'email' => [$message],
                ]);
            }

            throw $exception;
        }

        $patient->loadMissing('user');

        return response()->json([
            'data' => (new PhysioPatientListItemResource($patient))->resolve(),
        ], 201);
    }
}
