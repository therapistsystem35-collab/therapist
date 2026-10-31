<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Support\EncryptedId;
use App\Domains\Patients\DTO\Patient\AdminUpdatePatientIdentityData;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\AdminPatientService;
use App\Domains\Users\Models\User;
use App\Http\Support\Spa\SpaEncryptedId;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

final class AdminPatientDetailController extends Controller
{
    public function show(string $patient, AdminPatientService $adminPatients): JsonResponse
    {
        $patientId = SpaEncryptedId::decodeOrAbort($patient);
        $model = Patient::withoutGlobalScopes()->findOrFail($patientId);
        Gate::authorize('view', $model);

        $user = $adminPatients->find($patientId);

        return response()->json([
            'data' => $this->payload($model, $user),
        ]);
    }

    public function update(
        string $patient,
        Request $request,
        AdminPatientService $adminPatients,
    ): JsonResponse {
        $patientId = SpaEncryptedId::decodeOrAbort($patient);
        $model = Patient::withoutGlobalScopes()->findOrFail($patientId);
        Gate::authorize('update', $model);

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'middle_name' => ['nullable', 'string', 'max:80'],
            'date_of_birth' => ['nullable', 'date'],
            'gender' => ['nullable', 'string', 'in:male,female'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'nationality' => ['nullable', 'string', 'max:80'],
            'blood_type' => ['nullable', 'string', 'max:10'],
            'address' => ['nullable', 'string', 'max:500'],
        ]);

        $adminPatients->updateIdentity(
            (int) $model->user_id,
            new AdminUpdatePatientIdentityData(
                firstName: (string) $validated['first_name'],
                lastName: (string) $validated['last_name'],
                middleName: isset($validated['middle_name']) ? (string) $validated['middle_name'] : null,
                dateOfBirth: isset($validated['date_of_birth']) ? (string) $validated['date_of_birth'] : null,
                gender: isset($validated['gender']) ? (string) $validated['gender'] : null,
                email: isset($validated['email']) ? (string) $validated['email'] : null,
                phone: isset($validated['phone']) ? (string) $validated['phone'] : null,
                nationality: isset($validated['nationality']) ? (string) $validated['nationality'] : null,
                bloodType: isset($validated['blood_type']) ? (string) $validated['blood_type'] : null,
                address: isset($validated['address']) ? (string) $validated['address'] : null,
            ),
            $patientId,
        );

        $fresh = Patient::withoutGlobalScopes()->findOrFail($patientId);
        $user = $adminPatients->find($patientId);

        return response()->json(['data' => $this->payload($fresh, $user)]);
    }

    public function unlink(string $patient, Request $request, AdminPatientService $adminPatients): JsonResponse
    {
        $patientId = SpaEncryptedId::decodeOrAbort($patient);
        $model = Patient::withoutGlobalScopes()->findOrFail($patientId);
        Gate::authorize('delete', $model);

        $adminPatients->unlinkPatientRelationship(
            $patientId,
            (int) $request->user()->getAuthIdentifier(),
        );

        return response()->json(null, 204);
    }

    public function destroy(string $patient, Request $request, AdminPatientService $adminPatients): JsonResponse
    {
        $patientId = SpaEncryptedId::decodeOrAbort($patient);
        $model = Patient::withoutGlobalScopes()->findOrFail($patientId);
        Gate::authorize('delete', $model);

        $adminPatients->hardDeletePatient(
            $patientId,
            (int) $request->user()->getAuthIdentifier(),
        );

        return response()->json(null, 204);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Patient $patient, User $user): array
    {
        return [
            'id' => EncryptedId::encode((int) $patient->id),
            'user_id' => EncryptedId::encode((int) $user->id),
            'first_name' => (string) ($user->first_name ?? ''),
            'middle_name' => $user->middle_name,
            'last_name' => (string) ($user->last_name ?? ''),
            'email' => $user->email,
            'phone' => $user->phone,
            'date_of_birth' => $user->date_of_birth?->format('Y-m-d'),
            'gender' => $user->gender,
            'is_active' => (bool) $user->is_active,
            'therapist_id' => $patient->therapist_id
                ? EncryptedId::encode((int) $patient->therapist_id)
                : null,
        ];
    }
}
