<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Services\PhysioCaseSessionGuard;
use App\Domains\Patients\Actions\DeletePatientDocumentAction;
use App\Domains\Patients\Actions\Patient\UpdatePatientDocumentAction;
use App\Domains\Patients\Actions\UploadPatientDocumentFileAction;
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
use App\Domains\Patients\Models\PatientDocument;
use App\Domains\Patients\Models\PreviousRehabilation;
use App\Domains\Patients\Models\SurgicalHistory;
use App\Domains\Patients\Requests\MedicationHistoryRecordRules;
use App\Domains\Patients\Requests\PatientDocumentRecordRules;
use App\Domains\Patients\Requests\RehabilitationRecordRules;
use App\Domains\Patients\Requests\StoreMedicalHistoryRecordRules;
use App\Domains\Patients\Requests\SurgicalHistoryRecordRules;
use App\Domains\Patients\Requests\UpdateMedicalHistoryRecordRules;
use App\Domains\Patients\Services\MedicalHistoryService;
use App\Domains\Patients\Services\MedicationService;
use App\Domains\Patients\Services\PatientDocumentService;
use App\Domains\Patients\Services\PatientService;
use App\Domains\Patients\Services\RehabilitationService;
use App\Domains\Patients\Services\SurgicalHistoryService;
use App\Domains\Storage\Exceptions\StorageQuotaExceededException;
use App\Domains\Storage\Exceptions\UploadRateLimitException;
use App\Domains\Storage\Models\FileUsage;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Physio medical history (F9). Field names are kept stable for the React form.
 * Record ids in the JSON are EncryptedIds.
 */
final class PhysioMedicalHistoryController
{
    public function __construct(
        private readonly PatientService $patients,
        private readonly PhysioCaseSessionGuard $guard,
        private readonly MedicalHistoryService $history,
        private readonly RehabilitationService $rehab,
        private readonly SurgicalHistoryService $surgical,
        private readonly MedicationService $medications,
        private readonly PatientDocumentService $documents,
        private readonly UploadPatientDocumentFileAction $uploadDocument,
        private readonly UpdatePatientDocumentAction $updateDocument,
        private readonly DeletePatientDocumentAction $deleteDocument,
    ) {}

    public function show(string $patient): JsonResponse
    {
        $record = $this->patient($patient);
        $userId = (int) $record->user_id;

        return response()->json($this->payload($record, $userId));
    }

    public function storeChronic(Request $request, string $patient): JsonResponse
    {
        $record = $this->patient($patient, true);
        $this->blanks($request, ['form_chronic_since', 'form_chronic_notes']);
        $data = $request->validate(
            StoreMedicalHistoryRecordRules::chronicRules(),
            StoreMedicalHistoryRecordRules::messages(),
        );

        $this->createHistory(new CreateMedicalHistoryData(
            patientUserId: (int) $record->user_id,
            chronicDisease: trim((string) $data['form_chronic_disease']),
            allergies: null,
            since: $this->emptyToNull($data['form_chronic_since'] ?? null),
            notes: $this->emptyToNull($data['form_chronic_notes'] ?? null),
        ), 'form_chronic_disease');

        return $this->show($patient);
    }

    public function updateChronic(Request $request, string $patient, string $entry): JsonResponse
    {
        $record = $this->patient($patient, true);
        $row = $this->ownedHistory($record, $entry, true);
        $this->blanks($request, ['editForm_chronic_since', 'editForm_chronic_notes']);
        $data = $request->validate(
            UpdateMedicalHistoryRecordRules::chronicRules(),
            UpdateMedicalHistoryRecordRules::messages(),
        );

        $this->saveHistory($row, new UpdateMedicalHistoryData(
            chronicDisease: trim((string) $data['editForm_chronic_disease']),
            allergies: null,
            since: $this->emptyToNull($data['editForm_chronic_since'] ?? null),
            notes: $this->emptyToNull($data['editForm_chronic_notes'] ?? null),
        ), 'editForm_chronic_disease');

        return $this->show($patient);
    }

    public function destroyChronic(string $patient, string $entry): JsonResponse
    {
        $record = $this->patient($patient, true);
        $this->history->delete($this->ownedHistory($record, $entry, true));

        return $this->show($patient);
    }

    public function storeAllergy(Request $request, string $patient): JsonResponse
    {
        $record = $this->patient($patient, true);
        $this->blanks($request, ['form_allergy_since', 'form_allergy_notes']);
        $data = $request->validate(
            StoreMedicalHistoryRecordRules::allergyRules(),
            StoreMedicalHistoryRecordRules::messages(),
        );

        $this->createHistory(new CreateMedicalHistoryData(
            patientUserId: (int) $record->user_id,
            chronicDisease: null,
            allergies: trim((string) $data['form_allergies']),
            since: $this->emptyToNull($data['form_allergy_since'] ?? null),
            notes: $this->emptyToNull($data['form_allergy_notes'] ?? null),
        ), 'form_allergies');

        return $this->show($patient);
    }

    public function updateAllergy(Request $request, string $patient, string $entry): JsonResponse
    {
        $record = $this->patient($patient, true);
        $row = $this->ownedHistory($record, $entry, false);
        $this->blanks($request, ['editForm_allergy_since', 'editForm_allergy_notes']);
        $data = $request->validate(
            UpdateMedicalHistoryRecordRules::allergyRules(),
            UpdateMedicalHistoryRecordRules::messages(),
        );

        $this->saveHistory($row, new UpdateMedicalHistoryData(
            chronicDisease: null,
            allergies: trim((string) $data['editForm_allergies']),
            since: $this->emptyToNull($data['editForm_allergy_since'] ?? null),
            notes: $this->emptyToNull($data['editForm_allergy_notes'] ?? null),
        ), 'editForm_allergies');

        return $this->show($patient);
    }

    public function destroyAllergy(string $patient, string $entry): JsonResponse
    {
        $record = $this->patient($patient, true);
        $this->history->delete($this->ownedHistory($record, $entry, false));

        return $this->show($patient);
    }

    public function storeRehab(Request $request, string $patient): JsonResponse
    {
        $record = $this->patient($patient, true);
        $this->blanks($request, ['form_treatment_type', 'form_duration', 'form_clinic', 'form_rehab_notes']);
        $data = $request->validate(
            RehabilitationRecordRules::storeRules(),
            RehabilitationRecordRules::messages(),
        );

        try {
            $this->rehab->create(new CreateRehabilitationData(
                patientUserId: (int) $record->user_id,
                condition: trim((string) $data['form_condition']),
                treatmentType: $this->emptyToNull($data['form_treatment_type'] ?? null),
                duration: $this->emptyToNull($data['form_duration'] ?? null),
                clinic: $this->emptyToNull($data['form_clinic'] ?? null),
                notes: $this->emptyToNull($data['form_rehab_notes'] ?? null),
            ));
        } catch (ClinicalHistoryRequiredFieldException $exception) {
            throw ValidationException::withMessages(['form_condition' => $exception->getMessage()]);
        }

        return $this->show($patient);
    }

    public function updateRehab(Request $request, string $patient, string $entry): JsonResponse
    {
        $record = $this->patient($patient, true);
        $row = $this->owned($this->rehab->findById(EncryptedId::decode($entry)), $record);
        if (! $row instanceof PreviousRehabilation) {
            abort(404);
        }
        $this->blanks($request, ['editForm_treatment_type', 'editForm_duration', 'editForm_clinic', 'editForm_rehab_notes']);
        $data = $request->validate(
            RehabilitationRecordRules::updateRules(),
            RehabilitationRecordRules::messages(),
        );

        try {
            $this->rehab->update($row, new UpdateRehabilitationData(
                condition: trim((string) $data['editForm_condition']),
                treatmentType: $this->emptyToNull($data['editForm_treatment_type'] ?? null),
                duration: $this->emptyToNull($data['editForm_duration'] ?? null),
                clinic: $this->emptyToNull($data['editForm_clinic'] ?? null),
                notes: $this->emptyToNull($data['editForm_rehab_notes'] ?? null),
            ));
        } catch (ClinicalHistoryRequiredFieldException $exception) {
            throw ValidationException::withMessages(['editForm_condition' => $exception->getMessage()]);
        }

        return $this->show($patient);
    }

    public function destroyRehab(string $patient, string $entry): JsonResponse
    {
        $record = $this->patient($patient, true);
        $row = $this->owned($this->rehab->findById(EncryptedId::decode($entry)), $record);
        abort_unless($row instanceof PreviousRehabilation, 404);
        $this->rehab->delete($row);

        return $this->show($patient);
    }

    public function storeSurgical(Request $request, string $patient): JsonResponse
    {
        $record = $this->patient($patient, true);
        $this->blanks($request, ['form_surgery_date', 'form_hospital', 'form_surgeon', 'form_surgical_notes']);
        $data = $request->validate(
            SurgicalHistoryRecordRules::storeRules(),
            SurgicalHistoryRecordRules::messages(),
        );

        try {
            $this->surgical->create(new CreateSurgicalHistoryData(
                patientUserId: (int) $record->user_id,
                surgeryName: trim((string) $data['form_surgery_name']),
                surgeryDate: $this->emptyToNull($data['form_surgery_date'] ?? null),
                hospital: $this->emptyToNull($data['form_hospital'] ?? null),
                surgeon: $this->emptyToNull($data['form_surgeon'] ?? null),
                notes: $this->emptyToNull($data['form_surgical_notes'] ?? null),
            ));
        } catch (ClinicalHistoryRequiredFieldException $exception) {
            throw ValidationException::withMessages(['form_surgery_name' => $exception->getMessage()]);
        }

        return $this->show($patient);
    }

    public function updateSurgical(Request $request, string $patient, string $entry): JsonResponse
    {
        $record = $this->patient($patient, true);
        $row = $this->owned($this->surgical->findById(EncryptedId::decode($entry)), $record);
        if (! $row instanceof SurgicalHistory) {
            abort(404);
        }
        $this->blanks($request, ['editForm_surgery_date', 'editForm_hospital', 'editForm_surgeon', 'editForm_surgical_notes']);
        $data = $request->validate(
            SurgicalHistoryRecordRules::updateRules(),
            SurgicalHistoryRecordRules::messages(),
        );

        try {
            $this->surgical->update($row, new UpdateSurgicalHistoryData(
                surgeryName: trim((string) $data['editForm_surgery_name']),
                surgeryDate: $this->emptyToNull($data['editForm_surgery_date'] ?? null),
                hospital: $this->emptyToNull($data['editForm_hospital'] ?? null),
                surgeon: $this->emptyToNull($data['editForm_surgeon'] ?? null),
                notes: $this->emptyToNull($data['editForm_surgical_notes'] ?? null),
            ));
        } catch (ClinicalHistoryRequiredFieldException $exception) {
            throw ValidationException::withMessages(['editForm_surgery_name' => $exception->getMessage()]);
        }

        return $this->show($patient);
    }

    public function destroySurgical(string $patient, string $entry): JsonResponse
    {
        $record = $this->patient($patient, true);
        $row = $this->owned($this->surgical->findById(EncryptedId::decode($entry)), $record);
        abort_unless($row instanceof SurgicalHistory, 404);
        $this->surgical->delete($row);

        return $this->show($patient);
    }

    public function storeMedication(Request $request, string $patient): JsonResponse
    {
        $record = $this->patient($patient, true);
        $this->blanks($request, ['medForm_dosage', 'medForm_frequency', 'medForm_start_date', 'medForm_end_date']);
        $data = $request->validate(
            MedicationHistoryRecordRules::storeRules($request->input('medForm_start_date')),
            MedicationHistoryRecordRules::messages(),
        );

        try {
            $this->medications->create(new CreateMedicationData(
                patientUserId: (int) $record->user_id,
                medicationName: trim((string) $data['medForm_name']),
                dosage: $this->emptyToNull($data['medForm_dosage'] ?? null),
                frequency: $this->emptyToNull($data['medForm_frequency'] ?? null),
                startDate: $this->emptyToNull($data['medForm_start_date'] ?? null),
                endDate: $this->emptyToNull($data['medForm_end_date'] ?? null),
            ));
        } catch (MedicationEndDateBeforeStartDateException $exception) {
            throw ValidationException::withMessages(['medForm_end_date' => $exception->getMessage()]);
        }

        return $this->show($patient);
    }

    public function updateMedication(Request $request, string $patient, string $entry): JsonResponse
    {
        $record = $this->patient($patient, true);
        $row = $this->owned($this->medications->findById(EncryptedId::decode($entry)), $record);
        if (! $row instanceof MedicationHistory) {
            abort(404);
        }
        $this->blanks($request, ['medEditForm_dosage', 'medEditForm_frequency', 'medEditForm_start_date', 'medEditForm_end_date']);
        $data = $request->validate(
            MedicationHistoryRecordRules::updateRules($request->input('medEditForm_start_date')),
            MedicationHistoryRecordRules::messages(),
        );

        try {
            $this->medications->update($row, new UpdateMedicationData(
                medicationName: trim((string) $data['medEditForm_name']),
                dosage: $this->emptyToNull($data['medEditForm_dosage'] ?? null),
                frequency: $this->emptyToNull($data['medEditForm_frequency'] ?? null),
                startDate: $this->emptyToNull($data['medEditForm_start_date'] ?? null),
                endDate: $this->emptyToNull($data['medEditForm_end_date'] ?? null),
            ));
        } catch (MedicationEndDateBeforeStartDateException $exception) {
            throw ValidationException::withMessages(['medEditForm_end_date' => $exception->getMessage()]);
        }

        return $this->show($patient);
    }

    public function destroyMedication(string $patient, string $entry): JsonResponse
    {
        $record = $this->patient($patient, true);
        $row = $this->owned($this->medications->findById(EncryptedId::decode($entry)), $record);
        abort_unless($row instanceof MedicationHistory, 404);
        $this->medications->delete($row);

        return $this->show($patient);
    }

    public function storeDocument(Request $request, string $patient): JsonResponse
    {
        $record = $this->patient($patient, true);
        Gate::authorize('create', FileUsage::class);
        $profile = $request->user()?->therapistProfile;
        abort_if($profile === null, 403);

        $data = $request->validate(
            PatientDocumentRecordRules::uploadRules(),
            PatientDocumentRecordRules::uploadMessages(),
        );
        $file = $request->file('uploadFile');
        abort_unless($file instanceof UploadedFile, 422);

        try {
            $this->uploadDocument->execute(
                file: $file,
                therapistProfileId: (int) $profile->id,
                patientId: (int) $record->id,
                category: (string) ($data['uploadCategory'] ?? ''),
                uploadedBy: (int) auth()->id(),
            );
        } catch (StorageQuotaExceededException|UploadRateLimitException $exception) {
            throw ValidationException::withMessages(['uploadFile' => $exception->getMessage()]);
        }

        return $this->show($patient);
    }

    public function updateDocument(Request $request, string $patient, string $document): JsonResponse
    {
        $record = $this->patient($patient, true);
        $row = $this->ownedDocument($record, $document);
        $data = $request->validate(
            PatientDocumentRecordRules::editRules(),
            PatientDocumentRecordRules::editMessages(),
        );
        $extension = pathinfo((string) $row->file_name, PATHINFO_EXTENSION);
        $name = trim((string) $data['editFileName']).($extension !== '' ? '.'.$extension : '');

        $this->updateDocument->execute(
            documentId: (int) $row->id,
            fileName: $name,
            category: filled($data['editCategory'] ?? null) ? (string) $data['editCategory'] : null,
        );

        return $this->show($patient);
    }

    public function destroyDocument(string $patient, string $document): JsonResponse
    {
        $record = $this->patient($patient, true);
        $row = $this->ownedDocument($record, $document);
        $profile = auth()->user()?->therapistProfile;
        abort_if($profile === null, 403);
        $this->deleteDocument->execute((int) $row->id, (int) $profile->id);

        return $this->show($patient);
    }

    public function documentUrl(string $patient, string $document): JsonResponse
    {
        $record = $this->patient($patient);
        $row = $this->ownedDocument($record, $document);

        return response()->json([
            'url' => $this->documents->temporaryDownloadUrl($row),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Patient $patient, int $userId): array
    {
        $history = $this->history->listForPatient($userId);

        return [
            'name' => $patient->fullName(),
            'sleep_pattern' => $patient->sleep_pattern,
            'categories' => PatientDocumentRecordRules::CATEGORIES,
            'chronic' => $history
                ->filter(static fn (MedicalHistory $row): bool => filled($row->chronic_disease))
                ->map(fn (MedicalHistory $row): array => [
                    'id' => EncryptedId::encode((int) $row->id),
                    'name' => (string) $row->chronic_disease,
                    'since' => $this->date($row->since),
                    'since_label' => $this->label($row->since),
                    'notes' => $row->notes,
                ])->values()->all(),
            'allergies' => $history
                ->filter(static fn (MedicalHistory $row): bool => filled($row->allergies))
                ->map(fn (MedicalHistory $row): array => [
                    'id' => EncryptedId::encode((int) $row->id),
                    'name' => (string) $row->allergies,
                    'since' => $this->date($row->since),
                    'since_label' => $this->label($row->since),
                    'notes' => $row->notes,
                ])->values()->all(),
            'rehab' => $this->rehab->listForPatient($userId)->map(static fn (PreviousRehabilation $row): array => [
                'id' => EncryptedId::encode((int) $row->id),
                'condition' => (string) $row->condition,
                'treatment_type' => $row->treatment_type,
                'duration' => $row->duration,
                'clinic' => $row->clinic,
                'notes' => $row->notes,
            ])->values()->all(),
            'surgical' => $this->surgical->listForPatient($userId)->map(fn (SurgicalHistory $row): array => [
                'id' => EncryptedId::encode((int) $row->id),
                'name' => (string) $row->surgery_name,
                'date' => $this->date($row->surgery_date),
                'date_label' => $this->label($row->surgery_date),
                'hospital' => $row->hospital,
                'surgeon' => $row->surgeon,
                'notes' => $row->notes,
            ])->values()->all(),
            'medications' => $this->medications->listForPatient($userId)->map(fn (MedicationHistory $row): array => [
                'id' => EncryptedId::encode((int) $row->id),
                'name' => (string) $row->medicationm_name,
                'dosage' => $row->dosage,
                'frequency' => $row->frequency,
                'start_date' => $this->date($row->start_date),
                'end_date' => $this->date($row->end_date),
                'start_label' => $this->label($row->start_date),
                'end_label' => $this->label($row->end_date),
            ])->values()->all(),
            'documents' => $this->documents->listForPatientAndTherapist($userId, (int) auth()->id())
                ->map(static fn (PatientDocument $row): array => [
                    'id' => EncryptedId::encode((int) $row->id),
                    'file_name' => (string) $row->file_name,
                    'stem' => pathinfo((string) $row->file_name, PATHINFO_FILENAME),
                    'category' => $row->category,
                    'file_type' => $row->file_type,
                    'size' => $row->displayFileSize(),
                    'date' => $row->created_at?->format('M d, Y'),
                ])->values()->all(),
        ];
    }

    private function patient(string $encrypted, bool $update = false): Patient
    {
        $id = EncryptedId::decode($encrypted);
        $this->guard->authorizePatientOwnership($id, (int) auth()->id());
        $patient = $this->patients->findForTherapist($id, (int) auth()->id());
        abort_if($patient === null || $patient->user_id === null, 404);
        Gate::authorize($update ? 'update' : 'view', $patient);

        return $patient;
    }

    private function ownedHistory(Patient $patient, string $encrypted, bool $chronic): MedicalHistory
    {
        $row = $this->owned($this->history->findById(EncryptedId::decode($encrypted)), $patient);
        abort_unless(
            $row instanceof MedicalHistory
            && ($chronic ? filled($row->chronic_disease) : filled($row->allergies)),
            404,
        );

        return $row;
    }

    private function ownedDocument(Patient $patient, string $encrypted): PatientDocument
    {
        $row = $this->documents->findById(EncryptedId::decode($encrypted));
        abort_unless($row instanceof PatientDocument && (int) $row->user_id === (int) $patient->user_id, 404);

        return $row;
    }

    private function owned(?Model $row, Patient $patient): ?Model
    {
        if ($row === null || (int) $row->getAttribute('user_id') !== (int) $patient->user_id) {
            return null;
        }

        return $row;
    }

    private function createHistory(CreateMedicalHistoryData $data, string $field): void
    {
        try {
            $this->history->create($data);
        } catch (ClinicalHistoryRequiredFieldException $exception) {
            throw ValidationException::withMessages([$field => $exception->getMessage()]);
        }
    }

    private function saveHistory(MedicalHistory $row, UpdateMedicalHistoryData $data, string $field): void
    {
        try {
            $this->history->update($row, $data);
        } catch (ClinicalHistoryRequiredFieldException $exception) {
            throw ValidationException::withMessages([$field => $exception->getMessage()]);
        }
    }

    /**
     * @param  list<string>  $keys
     */
    private function blanks(Request $request, array $keys): void
    {
        $merged = [];

        foreach ($keys as $key) {
            if ($request->input($key) === '') {
                $merged[$key] = null;
            }
        }

        if ($merged !== []) {
            $request->merge($merged);
        }
    }

    private function emptyToNull(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function date(mixed $value): ?string
    {
        return $value instanceof CarbonInterface ? $value->format('Y-m-d') : null;
    }

    private function label(mixed $value): ?string
    {
        return $value instanceof CarbonInterface ? $value->format('M d, Y') : null;
    }
}
