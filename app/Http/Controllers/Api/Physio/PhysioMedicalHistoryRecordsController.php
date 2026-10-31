<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Patients\DTO\MedicalHistory\CreateMedicalHistoryData;
use App\Domains\Patients\DTO\MedicalHistory\UpdateMedicalHistoryData;
use App\Domains\Patients\DTO\Medication\CreateMedicationData;
use App\Domains\Patients\DTO\Medication\UpdateMedicationData;
use App\Domains\Patients\DTO\Rehabilitation\CreateRehabilitationData;
use App\Domains\Patients\DTO\Rehabilitation\UpdateRehabilitationData;
use App\Domains\Patients\DTO\SurgicalHistory\CreateSurgicalHistoryData;
use App\Domains\Patients\DTO\SurgicalHistory\UpdateSurgicalHistoryData;
use App\Domains\Patients\Exceptions\ClinicalHistoryRequiredFieldException;
use App\Domains\Patients\Exceptions\MedicationEndDateBeforeStartDateException;
use App\Domains\Patients\Models\MedicalHistory;
use App\Domains\Patients\Models\MedicationHistory;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Models\PreviousRehabilation;
use App\Domains\Patients\Models\SurgicalHistory;
use App\Domains\Patients\Requests\MedicationHistoryRecordRules;
use App\Domains\Patients\Requests\RehabilitationRecordRules;
use App\Domains\Patients\Requests\StoreMedicalHistoryRecordRules;
use App\Domains\Patients\Requests\SurgicalHistoryRecordRules;
use App\Domains\Patients\Requests\UpdateMedicalHistoryRecordRules;
use App\Domains\Patients\Services\MedicalHistoryService;
use App\Domains\Patients\Services\MedicationService;
use App\Domains\Patients\Services\PatientService;
use App\Domains\Patients\Services\RehabilitationService;
use App\Domains\Patients\Services\SurgicalHistoryService;
use App\Http\Controllers\Api\Physio\Concerns\ResolvesPhysioCaseContext;
use App\Http\Support\Spa\SpaEncryptedId;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class PhysioMedicalHistoryRecordsController extends Controller
{
    use ResolvesPhysioCaseContext;

    private const SECTIONS = ['chronic', 'allergy', 'surgical', 'rehab', 'medications'];

    public function store(
        Request $request,
        string $patient,
        string $section,
        PatientService $patients,
        MedicalHistoryService $medicalHistory,
        SurgicalHistoryService $surgical,
        RehabilitationService $rehab,
        MedicationService $medications,
    ): JsonResponse {
        $this->assertSection($section);
        $therapistId = (int) $request->user()?->getAuthIdentifier();
        $owned = $this->resolveOwnedPatient($patient, $therapistId, $patients);
        Gate::authorize('update', $owned);

        try {
            $payload = match ($section) {
                'chronic' => $this->storeChronic($request, $owned, $medicalHistory),
                'allergy' => $this->storeAllergy($request, $owned, $medicalHistory),
                'surgical' => $this->storeSurgical($request, $owned, $surgical),
                'rehab' => $this->storeRehab($request, $owned, $rehab),
                'medications' => $this->storeMedication($request, $owned, $medications),
                default => throw ValidationException::withMessages(['section' => ['Unknown section.']]),
            };
        } catch (ClinicalHistoryRequiredFieldException|MedicationEndDateBeforeStartDateException $exception) {
            throw ValidationException::withMessages(['record' => [$exception->getMessage()]]);
        }

        return response()->json(['data' => $payload], 201);
    }

    public function update(
        Request $request,
        string $patient,
        string $section,
        string $record,
        PatientService $patients,
        MedicalHistoryService $medicalHistory,
        SurgicalHistoryService $surgical,
        RehabilitationService $rehab,
        MedicationService $medications,
    ): JsonResponse {
        $this->assertSection($section);
        $therapistId = (int) $request->user()?->getAuthIdentifier();
        $owned = $this->resolveOwnedPatient($patient, $therapistId, $patients);
        Gate::authorize('update', $owned);
        $recordId = SpaEncryptedId::decodeOrAbort($record);

        try {
            $payload = match ($section) {
                'chronic', 'allergy' => $this->updateMedicalHistory($request, $owned, $section, $recordId, $medicalHistory),
                'surgical' => $this->updateSurgical($request, $owned, $recordId, $surgical),
                'rehab' => $this->updateRehab($request, $owned, $recordId, $rehab),
                'medications' => $this->updateMedication($request, $owned, $recordId, $medications),
                default => throw ValidationException::withMessages(['section' => ['Unknown section.']]),
            };
        } catch (ClinicalHistoryRequiredFieldException|MedicationEndDateBeforeStartDateException $exception) {
            throw ValidationException::withMessages(['record' => [$exception->getMessage()]]);
        }

        return response()->json(['data' => $payload]);
    }

    public function destroy(
        Request $request,
        string $patient,
        string $section,
        string $record,
        PatientService $patients,
        MedicalHistoryService $medicalHistory,
        SurgicalHistoryService $surgical,
        RehabilitationService $rehab,
        MedicationService $medications,
    ): JsonResponse {
        $this->assertSection($section);
        $therapistId = (int) $request->user()?->getAuthIdentifier();
        $owned = $this->resolveOwnedPatient($patient, $therapistId, $patients);
        $patientUserId = (int) $owned->user_id;
        Gate::authorize('update', $owned);
        $recordId = SpaEncryptedId::decodeOrAbort($record);

        match ($section) {
            'chronic', 'allergy' => $this->deleteOwnedMedicalHistory($medicalHistory, $patientUserId, $recordId, $section),
            'surgical' => $this->deleteOwnedSurgical($surgical, $patientUserId, $recordId),
            'rehab' => $this->deleteOwnedRehab($rehab, $patientUserId, $recordId),
            'medications' => $this->deleteOwnedMedication($medications, $patientUserId, $recordId),
            default => abort(404),
        };

        return response()->json([], 204);
    }

    private function assertSection(string $section): void
    {
        abort_unless(in_array($section, self::SECTIONS, true), 404);
    }

    /**
     * @return array<string, mixed>
     */
    private function storeChronic(Request $request, Patient $patient, MedicalHistoryService $service): array
    {
        $validated = $request->validate([
            'name' => StoreMedicalHistoryRecordRules::chronicRules()['form_chronic_disease'],
            'since' => StoreMedicalHistoryRecordRules::chronicRules()['form_chronic_since'],
            'notes' => StoreMedicalHistoryRecordRules::chronicRules()['form_chronic_notes'],
        ], [
            'name.required' => 'Condition name is required.',
            'name.max' => 'Condition name may not exceed '.StoreMedicalHistoryRecordRules::NAME_MAX_LENGTH.' characters.',
        ]);

        $row = $service->create(new CreateMedicalHistoryData(
            patientUserId: (int) $patient->user_id,
            chronicDisease: trim((string) $validated['name']),
            allergies: null,
            since: $this->nullTrim($validated['since'] ?? null),
            notes: $this->nullTrim($validated['notes'] ?? null),
        ));

        return [
            'id' => EncryptedId::encode((int) $row->id),
            'name' => (string) ($row->chronic_disease ?? ''),
            'since' => $row->since?->format('Y-m-d'),
            'notes' => $row->notes !== null ? (string) $row->notes : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function storeAllergy(Request $request, Patient $patient, MedicalHistoryService $service): array
    {
        $validated = $request->validate([
            'name' => StoreMedicalHistoryRecordRules::allergyRules()['form_allergies'],
            'since' => StoreMedicalHistoryRecordRules::allergyRules()['form_allergy_since'],
            'notes' => StoreMedicalHistoryRecordRules::allergyRules()['form_allergy_notes'],
        ], [
            'name.required' => 'Allergy name is required.',
            'name.max' => 'Allergy name may not exceed '.StoreMedicalHistoryRecordRules::NAME_MAX_LENGTH.' characters.',
        ]);

        $row = $service->create(new CreateMedicalHistoryData(
            patientUserId: (int) $patient->user_id,
            chronicDisease: null,
            allergies: trim((string) $validated['name']),
            since: $this->nullTrim($validated['since'] ?? null),
            notes: $this->nullTrim($validated['notes'] ?? null),
        ));

        return [
            'id' => EncryptedId::encode((int) $row->id),
            'name' => (string) ($row->allergies ?? ''),
            'since' => $row->since?->format('Y-m-d'),
            'notes' => $row->notes !== null ? (string) $row->notes : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function storeSurgical(Request $request, Patient $patient, SurgicalHistoryService $service): array
    {
        $validated = $request->validate([
            'surgery_name' => SurgicalHistoryRecordRules::storeRules()['form_surgery_name'],
            'surgery_date' => SurgicalHistoryRecordRules::storeRules()['form_surgery_date'],
            'hospital' => SurgicalHistoryRecordRules::storeRules()['form_hospital'],
            'surgeon' => SurgicalHistoryRecordRules::storeRules()['form_surgeon'],
            'notes' => SurgicalHistoryRecordRules::storeRules()['form_surgical_notes'],
        ]);

        $row = $service->create(new CreateSurgicalHistoryData(
            patientUserId: (int) $patient->user_id,
            surgeryName: trim((string) $validated['surgery_name']),
            surgeryDate: $this->nullTrim($validated['surgery_date'] ?? null),
            hospital: $this->nullTrim($validated['hospital'] ?? null),
            surgeon: $this->nullTrim($validated['surgeon'] ?? null),
            notes: $this->nullTrim($validated['notes'] ?? null),
        ));

        return [
            'id' => EncryptedId::encode((int) $row->id),
            'surgery_name' => (string) ($row->surgery_name ?? ''),
            'surgery_date' => $row->surgery_date?->format('Y-m-d'),
            'hospital' => $row->hospital !== null ? (string) $row->hospital : null,
            'surgeon' => $row->surgeon !== null ? (string) $row->surgeon : null,
            'notes' => $row->notes !== null ? (string) $row->notes : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function storeRehab(Request $request, Patient $patient, RehabilitationService $service): array
    {
        $validated = $request->validate([
            'condition' => RehabilitationRecordRules::storeRules()['form_condition'],
            'treatment_type' => RehabilitationRecordRules::storeRules()['form_treatment_type'],
            'duration' => RehabilitationRecordRules::storeRules()['form_duration'],
            'clinic' => RehabilitationRecordRules::storeRules()['form_clinic'],
            'notes' => RehabilitationRecordRules::storeRules()['form_rehab_notes'],
        ]);

        $row = $service->create(new CreateRehabilitationData(
            patientUserId: (int) $patient->user_id,
            condition: trim((string) $validated['condition']),
            treatmentType: $this->nullTrim($validated['treatment_type'] ?? null),
            duration: $this->nullTrim($validated['duration'] ?? null),
            clinic: $this->nullTrim($validated['clinic'] ?? null),
            notes: $this->nullTrim($validated['notes'] ?? null),
        ));

        return [
            'id' => EncryptedId::encode((int) $row->id),
            'condition' => (string) ($row->condition ?? ''),
            'treatment_type' => $row->treatment_type !== null ? (string) $row->treatment_type : null,
            'duration' => $row->duration !== null ? (string) $row->duration : null,
            'clinic' => $row->clinic !== null ? (string) $row->clinic : null,
            'notes' => $row->notes !== null ? (string) $row->notes : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function storeMedication(Request $request, Patient $patient, MedicationService $service): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:'.MedicationHistoryRecordRules::NAME_MAX_LENGTH],
            'dosage' => ['nullable', 'string', 'max:'.MedicationHistoryRecordRules::DOSAGE_MAX_LENGTH],
            'frequency' => ['nullable', 'string', 'max:'.MedicationHistoryRecordRules::FREQUENCY_MAX_LENGTH],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
        ], [
            'name.required' => 'Medication name is required.',
        ]);

        $row = $service->create(new CreateMedicationData(
            patientUserId: (int) $patient->user_id,
            medicationName: trim((string) $validated['name']),
            dosage: $this->nullTrim($validated['dosage'] ?? null),
            frequency: $this->nullTrim($validated['frequency'] ?? null),
            startDate: $this->nullTrim($validated['start_date'] ?? null),
            endDate: $this->nullTrim($validated['end_date'] ?? null),
        ));

        return [
            'id' => EncryptedId::encode((int) $row->id),
            'name' => (string) ($row->medicationm_name ?? ''),
            'dosage' => $row->dosage !== null ? (string) $row->dosage : null,
            'frequency' => $row->frequency !== null ? (string) $row->frequency : null,
            'start_date' => $row->start_date?->format('Y-m-d'),
            'end_date' => $row->end_date?->format('Y-m-d'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function updateMedicalHistory(
        Request $request,
        Patient $patient,
        string $section,
        int $recordId,
        MedicalHistoryService $service,
    ): array {
        $row = $this->ownedMedicalHistory($service, (int) $patient->user_id, $recordId, $section);
        $isChronic = $section === 'chronic';

        $validated = $request->validate(
            $isChronic
                ? [
                    'name' => UpdateMedicalHistoryRecordRules::chronicRules()['editForm_chronic_disease'],
                    'since' => UpdateMedicalHistoryRecordRules::chronicRules()['editForm_chronic_since'],
                    'notes' => UpdateMedicalHistoryRecordRules::chronicRules()['editForm_chronic_notes'],
                ]
                : [
                    'name' => UpdateMedicalHistoryRecordRules::allergyRules()['editForm_allergies'],
                    'since' => UpdateMedicalHistoryRecordRules::allergyRules()['editForm_allergy_since'],
                    'notes' => UpdateMedicalHistoryRecordRules::allergyRules()['editForm_allergy_notes'],
                ],
            [
                'name.required' => $isChronic ? 'Condition name is required.' : 'Allergy name is required.',
            ],
        );

        $updated = $service->update($row, new UpdateMedicalHistoryData(
            chronicDisease: $isChronic ? trim((string) $validated['name']) : null,
            allergies: $isChronic ? null : trim((string) $validated['name']),
            since: $this->nullTrim($validated['since'] ?? null),
            notes: $this->nullTrim($validated['notes'] ?? null),
        ));

        return [
            'id' => EncryptedId::encode((int) $updated->id),
            'name' => $isChronic
                ? (string) ($updated->chronic_disease ?? '')
                : (string) ($updated->allergies ?? ''),
            'since' => $updated->since?->format('Y-m-d'),
            'notes' => $updated->notes !== null ? (string) $updated->notes : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function updateSurgical(
        Request $request,
        Patient $patient,
        int $recordId,
        SurgicalHistoryService $service,
    ): array {
        $row = $this->ownedSurgical($service, (int) $patient->user_id, $recordId);
        $validated = $request->validate([
            'surgery_name' => SurgicalHistoryRecordRules::updateRules()['editForm_surgery_name'],
            'surgery_date' => SurgicalHistoryRecordRules::updateRules()['editForm_surgery_date'],
            'hospital' => SurgicalHistoryRecordRules::updateRules()['editForm_hospital'],
            'surgeon' => SurgicalHistoryRecordRules::updateRules()['editForm_surgeon'],
            'notes' => SurgicalHistoryRecordRules::updateRules()['editForm_surgical_notes'],
        ]);

        $updated = $service->update($row, new UpdateSurgicalHistoryData(
            surgeryName: trim((string) $validated['surgery_name']),
            surgeryDate: $this->nullTrim($validated['surgery_date'] ?? null),
            hospital: $this->nullTrim($validated['hospital'] ?? null),
            surgeon: $this->nullTrim($validated['surgeon'] ?? null),
            notes: $this->nullTrim($validated['notes'] ?? null),
        ));

        return [
            'id' => EncryptedId::encode((int) $updated->id),
            'surgery_name' => (string) ($updated->surgery_name ?? ''),
            'surgery_date' => $updated->surgery_date?->format('Y-m-d'),
            'hospital' => $updated->hospital !== null ? (string) $updated->hospital : null,
            'surgeon' => $updated->surgeon !== null ? (string) $updated->surgeon : null,
            'notes' => $updated->notes !== null ? (string) $updated->notes : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function updateRehab(
        Request $request,
        Patient $patient,
        int $recordId,
        RehabilitationService $service,
    ): array {
        $row = $this->ownedRehab($service, (int) $patient->user_id, $recordId);
        $validated = $request->validate([
            'condition' => RehabilitationRecordRules::updateRules()['editForm_condition'],
            'treatment_type' => RehabilitationRecordRules::updateRules()['editForm_treatment_type'],
            'duration' => RehabilitationRecordRules::updateRules()['editForm_duration'],
            'clinic' => RehabilitationRecordRules::updateRules()['editForm_clinic'],
            'notes' => RehabilitationRecordRules::updateRules()['editForm_rehab_notes'],
        ]);

        $updated = $service->update($row, new UpdateRehabilitationData(
            condition: trim((string) $validated['condition']),
            treatmentType: $this->nullTrim($validated['treatment_type'] ?? null),
            duration: $this->nullTrim($validated['duration'] ?? null),
            clinic: $this->nullTrim($validated['clinic'] ?? null),
            notes: $this->nullTrim($validated['notes'] ?? null),
        ));

        return [
            'id' => EncryptedId::encode((int) $updated->id),
            'condition' => (string) ($updated->condition ?? ''),
            'treatment_type' => $updated->treatment_type !== null ? (string) $updated->treatment_type : null,
            'duration' => $updated->duration !== null ? (string) $updated->duration : null,
            'clinic' => $updated->clinic !== null ? (string) $updated->clinic : null,
            'notes' => $updated->notes !== null ? (string) $updated->notes : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function updateMedication(
        Request $request,
        Patient $patient,
        int $recordId,
        MedicationService $service,
    ): array {
        $row = $this->ownedMedication($service, (int) $patient->user_id, $recordId);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:'.MedicationHistoryRecordRules::NAME_MAX_LENGTH],
            'dosage' => ['nullable', 'string', 'max:'.MedicationHistoryRecordRules::DOSAGE_MAX_LENGTH],
            'frequency' => ['nullable', 'string', 'max:'.MedicationHistoryRecordRules::FREQUENCY_MAX_LENGTH],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
        ]);

        $updated = $service->update($row, new UpdateMedicationData(
            medicationName: trim((string) $validated['name']),
            dosage: $this->nullTrim($validated['dosage'] ?? null),
            frequency: $this->nullTrim($validated['frequency'] ?? null),
            startDate: $this->nullTrim($validated['start_date'] ?? null),
            endDate: $this->nullTrim($validated['end_date'] ?? null),
        ));

        return [
            'id' => EncryptedId::encode((int) $updated->id),
            'name' => (string) ($updated->medicationm_name ?? ''),
            'dosage' => $updated->dosage !== null ? (string) $updated->dosage : null,
            'frequency' => $updated->frequency !== null ? (string) $updated->frequency : null,
            'start_date' => $updated->start_date?->format('Y-m-d'),
            'end_date' => $updated->end_date?->format('Y-m-d'),
        ];
    }

    private function ownedMedicalHistory(
        MedicalHistoryService $service,
        int $patientUserId,
        int $recordId,
        string $section,
    ): MedicalHistory {
        $row = $service->findById($recordId);
        abort_if(
            ! $row instanceof MedicalHistory
            || (int) $row->user_id !== $patientUserId
            || ($section === 'chronic' && blank($row->chronic_disease))
            || ($section === 'allergy' && blank($row->allergies)),
            404,
        );

        return $row;
    }

    private function ownedSurgical(SurgicalHistoryService $service, int $patientUserId, int $recordId): SurgicalHistory
    {
        $row = $service->findById($recordId);
        abort_if(! $row instanceof SurgicalHistory || (int) $row->user_id !== $patientUserId, 404);

        return $row;
    }

    private function ownedRehab(RehabilitationService $service, int $patientUserId, int $recordId): PreviousRehabilation
    {
        $row = $service->findById($recordId);
        abort_if(! $row instanceof PreviousRehabilation || (int) $row->user_id !== $patientUserId, 404);

        return $row;
    }

    private function ownedMedication(MedicationService $service, int $patientUserId, int $recordId): MedicationHistory
    {
        $row = $service->findById($recordId);
        abort_if(! $row instanceof MedicationHistory || (int) $row->user_id !== $patientUserId, 404);

        return $row;
    }

    private function deleteOwnedMedicalHistory(
        MedicalHistoryService $service,
        int $patientUserId,
        int $recordId,
        string $section,
    ): void {
        $service->delete($this->ownedMedicalHistory($service, $patientUserId, $recordId, $section));
    }

    private function deleteOwnedSurgical(SurgicalHistoryService $service, int $patientUserId, int $recordId): void
    {
        $service->delete($this->ownedSurgical($service, $patientUserId, $recordId));
    }

    private function deleteOwnedRehab(RehabilitationService $service, int $patientUserId, int $recordId): void
    {
        $service->delete($this->ownedRehab($service, $patientUserId, $recordId));
    }

    private function deleteOwnedMedication(MedicationService $service, int $patientUserId, int $recordId): void
    {
        $service->delete($this->ownedMedication($service, $patientUserId, $recordId));
    }

    private function nullTrim(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
