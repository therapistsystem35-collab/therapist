<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Actions\Patient\CreatePatientAction;
use App\Domains\Patients\DTO\Patient\CreatePatientData;
use App\Domains\Patients\Exceptions\PatientContactRequiredException;
use App\Domains\Patients\Exceptions\PatientLimitExceededException;
use App\Domains\Patients\Exceptions\PatientPracticeSettingRequiredException;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\PatientSearchService;
use App\Domains\Users\Support\PhoneE164Normalizer;
use App\Http\Resources\Api\Physio\PhysioPatientListItemResource;
use App\Http\Support\Spa\SpaEncryptedId;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class PhysioPatientLinkController extends Controller
{
    public function search(Request $request, PatientSearchService $search): JsonResponse
    {
        Gate::authorize('link', Patient::class);

        $validated = $request->validate([
            'phone' => ['nullable', 'string', 'max:40'],
            'first_name' => ['nullable', 'string', 'max:80'],
            'last_name' => ['nullable', 'string', 'max:80'],
            'date_of_birth' => ['nullable', 'date'],
            'email' => ['nullable', 'email'],
        ]);

        $result = $search->search([
            'phone' => (string) ($validated['phone'] ?? ''),
            'firstName' => (string) ($validated['first_name'] ?? ''),
            'lastName' => (string) ($validated['last_name'] ?? ''),
            'dob' => (string) ($validated['date_of_birth'] ?? ''),
            'email' => (string) ($validated['email'] ?? ''),
        ], (int) $request->user()->getAuthIdentifier());

        return response()->json($result);
    }

    public function link(Request $request, CreatePatientAction $createPatientAction): JsonResponse
    {
        Gate::authorize('link', Patient::class);

        $validated = $request->validate([
            'existing_user_id' => ['required', 'string'],
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'middle_name' => ['nullable', 'string', 'max:80'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:255'],
            'date_of_birth' => ['required', 'date', 'before:today', 'after:1900-01-01'],
            'gender' => ['required', 'string', 'in:male,female'],
            'is_clinic_patient' => ['sometimes', 'boolean'],
            'is_private_patient' => ['sometimes', 'boolean'],
        ]);

        $existingUserId = SpaEncryptedId::decodeOrAbort((string) $validated['existing_user_id']);
        $therapistUserId = (int) $request->user()->getAuthIdentifier();
        $phone = app(PhoneE164Normalizer::class)->format((string) ($validated['phone'] ?? '')) ?? '';
        $isClinic = (bool) ($validated['is_clinic_patient'] ?? true);
        $isPrivate = (bool) ($validated['is_private_patient'] ?? false);
        if (! $isClinic && ! $isPrivate) {
            $isClinic = true;
        }

        try {
            $patient = $createPatientAction->execute(
                new CreatePatientData(
                    therapistUserId: $therapistUserId,
                    firstName: (string) $validated['first_name'],
                    middleName: isset($validated['middle_name']) ? (string) $validated['middle_name'] : null,
                    lastName: (string) $validated['last_name'],
                    dateOfBirth: (string) $validated['date_of_birth'],
                    gender: (string) $validated['gender'],
                    phone: $phone !== '' ? $phone : null,
                    email: isset($validated['email']) ? (string) $validated['email'] : null,
                    guardianFirstName: null,
                    guardianLastName: null,
                    guardianPhone: null,
                    guardianRelationship: null,
                    isClinicPatient: $isClinic,
                    isPrivatePatient: $isPrivate,
                ),
                $therapistUserId,
                $existingUserId,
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
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        $patient->loadMissing('user');

        return response()->json([
            'data' => (new PhysioPatientListItemResource($patient))->resolve(),
            'meta' => ['linked_user_id' => EncryptedId::encode($existingUserId)],
        ], 201);
    }
}
