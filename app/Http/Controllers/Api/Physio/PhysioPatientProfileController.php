<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Actions\Patient\UpdatePatientProfileDetailsAction;
use App\Domains\Patients\DTO\Patient\UpdatePatientProfileDetailsData;
use App\Domains\Patients\Models\Patient;
use App\Http\Support\Spa\SpaEncryptedId;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

final class PhysioPatientProfileController extends Controller
{
    public function show(string $patient): JsonResponse
    {
        $model = Patient::query()->with('user')->findOrFail(SpaEncryptedId::decodeOrAbort($patient));
        Gate::authorize('view', $model);

        $user = $model->user;

        return response()->json([
            'data' => [
                'id' => EncryptedId::encode((int) $model->id),
                'first_name' => (string) ($user?->first_name ?? ''),
                'middle_name' => $user?->middle_name,
                'last_name' => (string) ($user?->last_name ?? ''),
                'phone' => (string) ($user?->phone ?? ''),
                'email' => $user?->email,
                'date_of_birth' => $user?->date_of_birth?->format('Y-m-d'),
                'gender' => (string) ($user?->gender ?? ''),
                'file_no' => (string) ($model->file_no ?? ''),
                'profession' => $model->profession,
                'note' => $model->note,
                'mother_name' => $model->mother_name,
                'father_name' => $model->father_name,
                'pmh' => $model->pmh,
                'family_history' => $model->family_history,
                'clinical_note' => $model->clinical_note,
                'appointment_reminders_enabled' => (bool) $model->appointment_reminders_enabled,
                'is_clinic_patient' => (bool) $model->is_clinic_patient,
                'is_private_patient' => (bool) $model->is_private_patient,
            ],
        ]);
    }

    public function update(
        string $patient,
        Request $request,
        UpdatePatientProfileDetailsAction $action,
    ): JsonResponse {
        $model = Patient::query()->with('user')->findOrFail(SpaEncryptedId::decodeOrAbort($patient));
        Gate::authorize('update', $model);

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'middle_name' => ['nullable', 'string', 'max:80'],
            'phone' => ['required', 'string', 'max:40'],
            'date_of_birth' => ['required', 'date'],
            'gender' => ['required', 'string', 'in:male,female'],
            'file_no' => ['nullable', 'string', 'max:80'],
            'profession' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:5000'],
            'mother_name' => ['nullable', 'string', 'max:80'],
            'father_name' => ['nullable', 'string', 'max:80'],
            'pmh' => ['nullable', 'string', 'max:10000'],
            'family_history' => ['nullable', 'string', 'max:10000'],
            'clinical_note' => ['nullable', 'string', 'max:10000'],
        ]);

        $updated = $action->execute($model, new UpdatePatientProfileDetailsData(
            firstName: (string) $validated['first_name'],
            middleName: isset($validated['middle_name']) ? (string) $validated['middle_name'] : null,
            lastName: (string) $validated['last_name'],
            fileNo: (string) ($validated['file_no'] ?? $model->file_no ?? ''),
            dateOfBirth: (string) $validated['date_of_birth'],
            gender: (string) $validated['gender'],
            phone: (string) $validated['phone'],
            motherName: isset($validated['mother_name']) ? (string) $validated['mother_name'] : $model->mother_name,
            profession: isset($validated['profession']) ? (string) $validated['profession'] : $model->profession,
            educationalLevel: $model->educational_level,
            maritalStatus: $model->marital_status,
            nbChildren: $model->nb_children !== null ? (int) $model->nb_children : null,
            refferedBy: $model->reffered_by,
            firstVisitDate: $model->first_visit_date?->format('Y-m-d'),
            note: isset($validated['note']) ? (string) $validated['note'] : $model->note,
            familyTel: $model->family_tel,
            fatherName: isset($validated['father_name']) ? (string) $validated['father_name'] : $model->father_name,
            diagnosis: $model->diagnosis,
            referredDate: $model->referred_date?->format('Y-m-d'),
            email: $model->user?->email,
            pmh: isset($validated['pmh']) ? (string) $validated['pmh'] : $model->pmh,
            familyHistory: isset($validated['family_history']) ? (string) $validated['family_history'] : $model->family_history,
            clinicalNote: isset($validated['clinical_note']) ? (string) $validated['clinical_note'] : $model->clinical_note,
            isClinicPatient: (bool) $model->is_clinic_patient,
            isPrivatePatient: (bool) $model->is_private_patient,
        ));

        return response()->json([
            'data' => ['id' => EncryptedId::encode((int) $updated->id)],
        ]);
    }
}
