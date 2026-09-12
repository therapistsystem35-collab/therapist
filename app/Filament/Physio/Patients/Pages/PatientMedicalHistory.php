<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Pages;

use App\Core\Support\Traits\AuthorizesPhysioPatientAccess;
use App\Core\Support\Traits\DecryptsRouteIds;
use App\Domains\Patients\Actions\MedicalHistory\CreateMedicalHistoryAction;
use App\Domains\Patients\Actions\MedicalHistory\DeleteMedicalHistoryAction;
use App\Domains\Patients\Actions\MedicalHistory\UpdateMedicalHistoryAction;
use App\Domains\Patients\Actions\Patient\UpdatePatientSleepPatternAction;
use App\Domains\Patients\Actions\DeletePatientDocumentAction;
use App\Domains\Patients\Actions\Patient\DownloadPatientDocumentAction;
use App\Domains\Patients\Actions\Patient\UpdatePatientDocumentAction;
use App\Domains\Patients\Actions\Rehabilitation\CreateRehabilitationAction;
use App\Domains\Patients\Actions\Rehabilitation\DeleteRehabilitationAction;
use App\Domains\Patients\Actions\Rehabilitation\UpdateRehabilitationAction;
use App\Domains\Patients\Actions\SurgicalHistory\CreateSurgicalHistoryAction;
use App\Domains\Patients\Actions\SurgicalHistory\DeleteSurgicalHistoryAction;
use App\Domains\Patients\Actions\SurgicalHistory\UpdateSurgicalHistoryAction;
use App\Domains\Patients\Actions\UploadPatientDocumentFileAction;
use App\Domains\Patients\DTO\MedicalHistory\CreateMedicalHistoryData;
use App\Domains\Patients\DTO\MedicalHistory\UpdateMedicalHistoryData;
use App\Domains\Patients\DTO\Patient\UpdatePatientSleepPatternData;
use App\Domains\Patients\DTO\Rehabilitation\CreateRehabilitationData;
use App\Domains\Patients\DTO\Rehabilitation\UpdateRehabilitationData;
use App\Domains\Patients\DTO\SurgicalHistory\CreateSurgicalHistoryData;
use App\Domains\Patients\DTO\SurgicalHistory\UpdateSurgicalHistoryData;
use App\Domains\Patients\Exceptions\ClinicalHistoryRequiredFieldException;
use App\Domains\Patients\Exceptions\PatientDocumentFileNotFoundException;
use App\Domains\Patients\Interface\Services\IMedicalHistoryService;
use App\Domains\Patients\Interface\Services\IPatientDocumentService;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Interface\Services\IRehabilitationService;
use App\Domains\Patients\Interface\Services\ISurgicalHistoryService;
use App\Domains\Patients\Models\MedicalHistory;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Models\PatientDocument;
use App\Domains\Patients\Models\PreviousRehabilation;
use App\Domains\Patients\Models\SurgicalHistory;
use App\Domains\Patients\Requests\StoreMedicalHistoryRecordRules;
use App\Domains\Patients\Requests\UpdateMedicalHistoryRecordRules;
use App\Domains\Storage\Exceptions\StorageQuotaExceededException;
use App\Domains\Storage\Exceptions\UploadRateLimitException;
use App\Domains\Storage\Models\FileUsage;
use App\Filament\Physio\Concerns\BuildsPhysioPatientBreadcrumbs;
use App\Filament\Physio\Patients\Concerns\ManagesPatientMedications;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class PatientMedicalHistory extends Page
{
    use AuthorizesPhysioPatientAccess;
    use BuildsPhysioPatientBreadcrumbs;
    use DecryptsRouteIds;
    use ManagesPatientMedications;
    use WithFileUploads;

    public const REHAB_CONDITION_MAX_LENGTH = 255;

    public const REHAB_TREATMENT_TYPE_MAX_LENGTH = 255;

    public const REHAB_DURATION_MAX_LENGTH = 100;

    public const REHAB_CLINIC_MAX_LENGTH = 255;

    public const REHAB_NOTES_MAX_LENGTH = 2000;

    public const SURGICAL_NAME_MAX_LENGTH = 255;

    public const SURGICAL_HOSPITAL_MAX_LENGTH = 255;

    public const SURGICAL_SURGEON_MAX_LENGTH = 255;

    public const SURGICAL_NOTES_MAX_LENGTH = 2000;

    public const FILE_NAME_MAX_LENGTH = 200;

    public const SLEEP_PATTERN_MAX_LENGTH = 5000;

    public const TABLE_FILE_NAME_PREVIEW_LENGTH = 16;

    public const TABLE_CATEGORY_PREVIEW_LENGTH = 16;

    /** @var list<string> */
    public const DOCUMENT_CATEGORIES = [
        'X-ray',
        'MRI / CT scan',
        'Lab result',
        'Referral letter',
        'Insurance document',
        'Consent form',
        'Progress report',
        'Other',
    ];

    public string $encryptedPatientId = '';

    protected static ?string $slug = 'patients/medical-history';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = '';

    protected ?string $heading = '';

    protected ?string $subheading = '';

    protected string $view = 'filament.physio.patients.folders.medical-history';

    public static function canAccess(): bool
    {
        return auth()->user()?->isPhysioTherapist() ?? false;
    }

    public Patient $patient;

    public Collection $chronicRecords;

    public Collection $allergyRecords;

    public Collection $rehabRecords;

    public Collection $surgicalRecords;

    public Collection $documents;

    public int $chronicTotal = 0;

    public int $allergyTotal = 0;

    public int $rehabTotal = 0;

    public int $surgicalTotal = 0;

    /** @var array<string, bool> */
    public array $loadedSections = [];

    public ?string $loadingSection = null;

    public bool $showAddForm = false;

    public string $activeSection = 'chronic';

    public ?string $form_chronic_disease = null;

    public ?string $form_allergies = null;

    public ?string $form_chronic_notes = null;

    public ?string $form_allergy_notes = null;

    public ?string $form_chronic_since = null;

    public ?string $form_allergy_since = null;

    public ?string $form_rehab_notes = null;

    public ?string $form_condition = null;

    public ?string $form_treatment_type = null;

    public ?string $form_duration = null;

    public ?string $form_clinic = null;

    public ?string $form_surgery_name = null;

    public ?string $form_surgery_date = null;

    public ?string $form_hospital = null;

    public ?string $form_surgeon = null;

    public ?string $form_surgical_notes = null;

    public ?string $sleepPatternForm = null;

    public bool $editingSleepPattern = false;

    public ?int $editingId = null;

    public ?string $editForm_chronic_disease = null;

    public ?string $editForm_allergies = null;

    public ?string $editForm_chronic_notes = null;

    public ?string $editForm_allergy_notes = null;

    public ?string $editForm_chronic_since = null;

    public ?string $editForm_allergy_since = null;

    public ?int $deletingId = null;

    public ?int $rehabEditingId = null;

    public ?string $editForm_condition = null;

    public ?string $editForm_treatment_type = null;

    public ?string $editForm_duration = null;

    public ?string $editForm_clinic = null;

    public ?string $editForm_rehab_notes = null;

    public ?int $rehabDeletingId = null;

    public ?int $surgicalEditingId = null;

    public ?string $editForm_surgery_name = null;

    public ?string $editForm_surgery_date = null;

    public ?string $editForm_hospital = null;

    public ?string $editForm_surgeon = null;

    public ?string $editForm_surgical_notes = null;

    public ?int $surgicalDeletingId = null;

    public bool $showUploadForm = false;

    public ?string $uploadCategory = null;

    public mixed $uploadFile = null;

    public ?int $deletingDocumentId = null;

    public ?int $editingDocumentId = null;

    public string $editFileName = '';

    public ?string $editCategory = null;

    public string $editFileExtension = '';

    public int $chronicPage = 1;

    public int $allergyPage = 1;

    public int $chronicPerPage = 10;

    public int $allergyPerPage = 10;

    public int $rehabPage = 1;

    public int $surgicalPage = 1;

    public int $rehabPerPage = 10;

    public int $surgicalPerPage = 10;

    public int $documentsPage = 1;

    public int $documentsPerPage = 10;

    public int $documentTotal = 0;

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $patientId = $this->decryptPatientId();
        $this->encryptedPatientId = $this->encryptedPatientIdFromRequest($patientId);
        $this->authorizePatientOwnership($patientId);

        $patient = app(IPatientService::class)
            ->findForTherapist($patientId, $this->therapistUserId());
        if (! $patient) {
            abort(404);
        }

        $this->patient = $patient;
        $this->authorize('view', $this->patient);

        $this->sleepPatternForm = $patient->sleep_pattern;

        $this->chronicRecords = new Collection;
        $this->allergyRecords = new Collection;
        $this->rehabRecords = new Collection;
        $this->surgicalRecords = new Collection;
        $this->medicationRecords = new Collection;
        $this->documents = new Collection;

        $this->refreshSectionCounts();
        $this->loadChronicPage();
        $this->loadAllergyPage();
        $this->loadedSections['chronic'] = true;
        $this->loadedSections['allergy'] = true;

        if (is_string(session('error')) && session('error') !== '') {
            $this->notifyError(session('error'));
        }
    }

    /**
     * @return list<array{label: string, url: string|null}>
     */
    public function getPageBreadcrumbItems(): array
    {
        return $this->patientSectionPageBreadcrumbItems(
            $this->patient,
            $this->encryptedPatientId,
            'Health Profile',
        );
    }

    public function loadSection(string $section): void
    {
        if (($this->loadedSections[$section] ?? false) === true) {
            return;
        }

        if (! in_array($section, ['rehab', 'surgical', 'medications', 'documents'], true)) {
            return;
        }

        $this->loadingSection = $section;

        match ($section) {
            'rehab' => $this->loadRehabPage(),
            'surgical' => $this->loadSurgicalPage(),
            'medications' => $this->reloadMedicationSection(),
            'documents' => $this->reloadDocumentsSection(),
            default => null,
        };

        $this->loadedSections[$section] = true;
        $this->loadingSection = null;
    }

    public function loadDocuments(): void
    {
        $this->reloadDocumentsSection();
    }

    public function showAdd(string $section = 'chronic'): void
    {
        $this->authorize('update', $this->patient);
        $this->activeSection = $section;
        $this->showAddForm = true;
        $this->editingId = null;
        $this->deletingId = null;
        $this->rehabEditingId = null;
        $this->rehabDeletingId = null;
        $this->surgicalEditingId = null;
        $this->surgicalDeletingId = null;
        $this->clearDocumentUiState();
        $this->clearMedicationUiState();
        $this->editingSleepPattern = false;
        $this->resetAddForm();

        if ($section === 'chronic') {
            $this->chronicPage = $this->chronicLastPage;
            $this->loadChronicPage();
        } elseif ($section === 'allergy') {
            $this->allergyPage = $this->allergyLastPage;
            $this->loadAllergyPage();
        } elseif (in_array($section, ['rehab', 'surgical'], true)) {
            $this->loadSection($section);
        }
    }

    public function cancelAdd(): void
    {
        $this->showAddForm = false;
        $this->resetAddForm();
    }

    public function cancelAddForTabSwitch(string $section): void
    {
        $this->showAddForm = false;
        $this->activeSection = $section;
        $this->resetAddForm();
    }

    public function resetAddForm(): void
    {
        $this->form_chronic_disease = null;
        $this->form_allergies = null;
        $this->form_chronic_notes = null;
        $this->form_allergy_notes = null;
        $this->form_chronic_since = null;
        $this->form_allergy_since = null;
        $this->form_rehab_notes = null;
        $this->form_condition = null;
        $this->form_treatment_type = null;
        $this->form_duration = null;
        $this->form_clinic = null;
        $this->form_surgery_name = null;
        $this->form_surgery_date = null;
        $this->form_hospital = null;
        $this->form_surgeon = null;
        $this->form_surgical_notes = null;
    }

    public function saveChronicCondition(): void
    {
        $this->authorize('update', $this->patient);
        $this->validateMedicalHistory(
            StoreMedicalHistoryRecordRules::chronicRules(),
            StoreMedicalHistoryRecordRules::messages(),
        );

        $data = new CreateMedicalHistoryData(
            patientUserId: $this->patient->user_id,
            chronicDisease: trim((string) $this->form_chronic_disease),
            allergies: null,
            since: $this->emptyToNull($this->form_chronic_since),
            notes: $this->emptyToNull($this->form_chronic_notes),
        );

        try {
            app(CreateMedicalHistoryAction::class)->execute($data);
        } catch (ClinicalHistoryRequiredFieldException $exception) {
            $this->notifyError($exception->getMessage());

            return;
        }

        $this->finishSave('Chronic condition added.', 'chronic');
    }

    public function saveAllergy(): void
    {
        $this->authorize('update', $this->patient);
        $this->validateMedicalHistory(
            StoreMedicalHistoryRecordRules::allergyRules(),
            StoreMedicalHistoryRecordRules::messages(),
        );

        $data = new CreateMedicalHistoryData(
            patientUserId: $this->patient->user_id,
            chronicDisease: null,
            allergies: trim((string) $this->form_allergies),
            since: $this->emptyToNull($this->form_allergy_since),
            notes: $this->emptyToNull($this->form_allergy_notes),
        );

        try {
            app(CreateMedicalHistoryAction::class)->execute($data);
        } catch (ClinicalHistoryRequiredFieldException $exception) {
            $this->notifyError($exception->getMessage());

            return;
        }

        $this->finishSave('Allergy added.', 'allergy');
    }

    public function edit(int $id): void
    {
        $this->authorize('update', $this->patient);

        $record = $this->findOwnedRecord($id);
        if (! $record instanceof MedicalHistory) {
            $this->notifyError('Record not found.');

            return;
        }

        $this->editingId = $id;
        $this->showAddForm = false;
        $this->deletingId = null;
        $this->rehabEditingId = null;
        $this->rehabDeletingId = null;
        $this->surgicalEditingId = null;
        $this->surgicalDeletingId = null;
        $this->clearDocumentUiState();
        $this->clearMedicationUiState();
        $this->editingSleepPattern = false;
        $this->activeSection = filled($record->chronic_disease) ? 'chronic' : 'allergy';
        $this->editForm_chronic_disease = $record->chronic_disease;
        $this->editForm_allergies = $record->allergies;
        $this->editForm_chronic_notes = filled($record->chronic_disease) ? $record->notes : null;
        $this->editForm_allergy_notes = filled($record->allergies) ? $record->notes : null;
        $this->editForm_chronic_since = filled($record->chronic_disease) ? $record->since?->format('Y-m-d') : null;
        $this->editForm_allergy_since = filled($record->allergies) ? $record->since?->format('Y-m-d') : null;

        if (filled($record->chronic_disease)) {
            $this->focusChronicPageForRecord($id);
        } else {
            $this->focusAllergyPageForRecord($id);
        }
    }

    public function cancelEdit(): void
    {
        $this->editingId = null;
    }

    public function update(): void
    {
        $this->authorize('update', $this->patient);

        $record = $this->findOwnedRecord((int) $this->editingId);
        if (! $record instanceof MedicalHistory) {
            $this->notifyError('Record not found.');

            return;
        }

        $isChronic = filled($record->chronic_disease);

        $this->validateMedicalHistory(
            $isChronic
                ? UpdateMedicalHistoryRecordRules::chronicRules()
                : UpdateMedicalHistoryRecordRules::allergyRules(),
            UpdateMedicalHistoryRecordRules::messages(),
        );

        $data = new UpdateMedicalHistoryData(
            chronicDisease: $isChronic ? trim((string) $this->editForm_chronic_disease) : null,
            allergies: $isChronic ? null : trim((string) $this->editForm_allergies),
            since: $this->emptyToNull($isChronic ? $this->editForm_chronic_since : $this->editForm_allergy_since),
            notes: $this->emptyToNull($isChronic ? $this->editForm_chronic_notes : $this->editForm_allergy_notes),
        );

        try {
            app(UpdateMedicalHistoryAction::class)->execute($record, $data);
        } catch (ClinicalHistoryRequiredFieldException $exception) {
            $this->notifyError($exception->getMessage());

            return;
        }

        $this->editingId = null;

        if ($isChronic) {
            $this->reloadChronicSection();
        } else {
            $this->reloadAllergySection();
        }

        $this->notifySuccess($isChronic ? 'Chronic condition updated.' : 'Allergy updated.');
    }

    public function confirmDelete(int $id): void
    {
        $this->authorize('update', $this->patient);
        $this->deletingId = $id;
        $this->editingId = null;
        $this->showAddForm = false;
        $this->rehabEditingId = null;
        $this->rehabDeletingId = null;
        $this->surgicalEditingId = null;
        $this->surgicalDeletingId = null;
        $this->clearDocumentUiState();
        $this->clearMedicationUiState();
        $this->editingSleepPattern = false;

        $record = $this->findOwnedRecord($id);
        if ($record instanceof MedicalHistory) {
            if (filled($record->chronic_disease)) {
                $this->focusChronicPageForRecord($id);
            } else {
                $this->focusAllergyPageForRecord($id);
            }
        }
    }

    public function cancelDelete(): void
    {
        $this->deletingId = null;
    }

    public function delete(): void
    {
        $this->authorize('update', $this->patient);

        $record = $this->findOwnedRecord((int) $this->deletingId);
        if (! $record instanceof MedicalHistory) {
            $this->notifyError('Record not found.');

            return;
        }

        $isChronic = filled($record->chronic_disease);

        app(DeleteMedicalHistoryAction::class)->execute($record);

        $this->deletingId = null;

        if ($isChronic) {
            $this->reloadChronicSection();
        } else {
            $this->reloadAllergySection();
        }

        $this->notifySuccess($isChronic ? 'Chronic condition deleted.' : 'Allergy deleted.');
    }

    public function getChronicLastPageProperty(): int
    {
        return max(1, (int) ceil($this->chronicTotal / max(1, $this->chronicPerPage)));
    }

    public function getAllergyLastPageProperty(): int
    {
        return max(1, (int) ceil($this->allergyTotal / max(1, $this->allergyPerPage)));
    }

    public function getRehabLastPageProperty(): int
    {
        return max(1, (int) ceil($this->rehabTotal / max(1, $this->rehabPerPage)));
    }

    public function getSurgicalLastPageProperty(): int
    {
        return max(1, (int) ceil($this->surgicalTotal / max(1, $this->surgicalPerPage)));
    }

    public function getDocumentsLastPageProperty(): int
    {
        return max(1, (int) ceil($this->documentTotal / max(1, $this->documentsPerPage)));
    }

    public function getEffectiveChronicPageProperty(): int
    {
        return max(1, min($this->chronicPage, $this->chronicLastPage));
    }

    public function getEffectiveAllergyPageProperty(): int
    {
        return max(1, min($this->allergyPage, $this->allergyLastPage));
    }

    public function getEffectiveRehabPageProperty(): int
    {
        return max(1, min($this->rehabPage, $this->rehabLastPage));
    }

    public function getEffectiveSurgicalPageProperty(): int
    {
        return max(1, min($this->surgicalPage, $this->surgicalLastPage));
    }

    public function getEffectiveDocumentsPageProperty(): int
    {
        return max(1, min($this->documentsPage, $this->documentsLastPage));
    }

    public function getChronicRowOffsetProperty(): int
    {
        return ($this->effectiveChronicPage - 1) * $this->chronicPerPage;
    }

    public function getAllergyRowOffsetProperty(): int
    {
        return ($this->effectiveAllergyPage - 1) * $this->allergyPerPage;
    }

    public function getRehabRowOffsetProperty(): int
    {
        return ($this->effectiveRehabPage - 1) * $this->rehabPerPage;
    }

    public function getSurgicalRowOffsetProperty(): int
    {
        return ($this->effectiveSurgicalPage - 1) * $this->surgicalPerPage;
    }

    public function nameMaxLength(): int
    {
        return StoreMedicalHistoryRecordRules::NAME_MAX_LENGTH;
    }

    public function notesMaxLength(): int
    {
        return StoreMedicalHistoryRecordRules::NOTES_MAX_LENGTH;
    }

    public function sleepPatternMaxLength(): int
    {
        return self::SLEEP_PATTERN_MAX_LENGTH;
    }

    public function saveSleepPattern(): void
    {
        $this->authorize('update', $this->patient);

        try {
            $this->validate([
                'sleepPatternForm' => ['nullable', 'string', 'max:'.self::SLEEP_PATTERN_MAX_LENGTH],
            ], [
                'sleepPatternForm.max' => 'Sleep pattern may not exceed '.self::SLEEP_PATTERN_MAX_LENGTH.' characters.',
            ]);
        } catch (ValidationException $exception) {
            $this->notifyValidationFailure($exception);

            throw $exception;
        }

        $updated = app(UpdatePatientSleepPatternAction::class)->execute(
            $this->patient,
            new UpdatePatientSleepPatternData(
                sleepPattern: $this->emptyToNull($this->sleepPatternForm),
            ),
        );

        $this->patient = $updated;
        $this->sleepPatternForm = $updated->sleep_pattern;
        $this->editingSleepPattern = false;

        $this->notifySuccess('Sleep pattern saved.');
    }

    public function editSleepPattern(): void
    {
        $this->authorize('update', $this->patient);
        $this->editingSleepPattern = true;
        $this->sleepPatternForm = $this->patient->sleep_pattern;
        $this->showAddForm = false;
        $this->editingId = null;
        $this->deletingId = null;
        $this->rehabEditingId = null;
        $this->rehabDeletingId = null;
        $this->surgicalEditingId = null;
        $this->surgicalDeletingId = null;
        $this->clearDocumentUiState();
        $this->clearMedicationUiState();
    }

    public function cancelEditSleepPattern(): void
    {
        $this->editingSleepPattern = false;
        $this->sleepPatternForm = $this->patient->sleep_pattern;
        $this->resetValidation(['sleepPatternForm']);
    }

    public function rehabConditionMaxLength(): int
    {
        return self::REHAB_CONDITION_MAX_LENGTH;
    }

    public function rehabTreatmentTypeMaxLength(): int
    {
        return self::REHAB_TREATMENT_TYPE_MAX_LENGTH;
    }

    public function rehabDurationMaxLength(): int
    {
        return self::REHAB_DURATION_MAX_LENGTH;
    }

    public function rehabClinicMaxLength(): int
    {
        return self::REHAB_CLINIC_MAX_LENGTH;
    }

    public function rehabNotesMaxLength(): int
    {
        return self::REHAB_NOTES_MAX_LENGTH;
    }

    public function saveRehab(): void
    {
        $this->authorize('update', $this->patient);

        $this->validateRehabilitation($this->rehabStoreRules());

        $data = new CreateRehabilitationData(
            patientUserId: $this->patient->user_id,
            condition: trim((string) $this->form_condition),
            treatmentType: $this->emptyToNull($this->form_treatment_type),
            duration: $this->emptyToNull($this->form_duration),
            clinic: $this->emptyToNull($this->form_clinic),
            notes: $this->emptyToNull($this->form_rehab_notes),
        );

        try {
            app(CreateRehabilitationAction::class)->execute($data);
        } catch (ClinicalHistoryRequiredFieldException $exception) {
            $this->notifyError($exception->getMessage());

            return;
        }

        $this->completeInlineAddForm();
        $this->reloadRehabSection();
        $this->notifySuccess('Rehabilitation record added.');
    }

    public function editRehab(int $id): void
    {
        $this->authorize('update', $this->patient);

        $record = $this->findOwnedRehabRecord($id);
        if (! $record instanceof PreviousRehabilation) {
            $this->notifyError('Record not found.');

            return;
        }

        $this->rehabEditingId = $id;
        $this->showAddForm = false;
        $this->editingId = null;
        $this->deletingId = null;
        $this->rehabDeletingId = null;
        $this->surgicalEditingId = null;
        $this->surgicalDeletingId = null;
        $this->clearDocumentUiState();
        $this->clearMedicationUiState();
        $this->editingSleepPattern = false;
        $this->editForm_condition = $record->condition;
        $this->editForm_treatment_type = $record->treatment_type;
        $this->editForm_duration = $record->duration;
        $this->editForm_clinic = $record->clinic;
        $this->editForm_rehab_notes = $record->notes;
    }

    public function cancelEditRehab(): void
    {
        $this->rehabEditingId = null;
    }

    public function updateRehab(): void
    {
        $this->authorize('update', $this->patient);

        $this->validateRehabilitation($this->rehabUpdateRules());

        $record = $this->findOwnedRehabRecord((int) $this->rehabEditingId);
        if (! $record instanceof PreviousRehabilation) {
            $this->notifyError('Record not found.');

            return;
        }

        $data = new UpdateRehabilitationData(
            condition: trim((string) $this->editForm_condition),
            treatmentType: $this->emptyToNull($this->editForm_treatment_type),
            duration: $this->emptyToNull($this->editForm_duration),
            clinic: $this->emptyToNull($this->editForm_clinic),
            notes: $this->emptyToNull($this->editForm_rehab_notes),
        );

        try {
            app(UpdateRehabilitationAction::class)->execute($record, $data);
        } catch (ClinicalHistoryRequiredFieldException $exception) {
            $this->notifyError($exception->getMessage());

            return;
        }

        $this->rehabEditingId = null;
        $this->reloadRehabSection();
        $this->notifySuccess('Rehabilitation record updated.');
    }

    public function confirmDeleteRehab(int $id): void
    {
        $this->authorize('update', $this->patient);
        $this->rehabDeletingId = $id;
        $this->rehabEditingId = null;
        $this->editingId = null;
        $this->deletingId = null;
        $this->surgicalEditingId = null;
        $this->surgicalDeletingId = null;
        $this->clearDocumentUiState();
        $this->clearMedicationUiState();
        $this->editingSleepPattern = false;
        $this->showAddForm = false;
    }

    public function cancelDeleteRehab(): void
    {
        $this->rehabDeletingId = null;
    }

    public function deleteRehab(): void
    {
        $this->authorize('update', $this->patient);

        $record = $this->findOwnedRehabRecord((int) $this->rehabDeletingId);
        if (! $record instanceof PreviousRehabilation) {
            $this->notifyError('Record not found.');

            return;
        }

        app(DeleteRehabilitationAction::class)->execute($record);

        $this->rehabDeletingId = null;
        $this->reloadRehabSection();
        $this->notifySuccess('Rehabilitation record deleted.');
    }

    public function surgicalNameMaxLength(): int
    {
        return self::SURGICAL_NAME_MAX_LENGTH;
    }

    public function surgicalHospitalMaxLength(): int
    {
        return self::SURGICAL_HOSPITAL_MAX_LENGTH;
    }

    public function surgicalSurgeonMaxLength(): int
    {
        return self::SURGICAL_SURGEON_MAX_LENGTH;
    }

    public function surgicalNotesMaxLength(): int
    {
        return self::SURGICAL_NOTES_MAX_LENGTH;
    }

    public function saveSurgical(): void
    {
        $this->authorize('update', $this->patient);

        $this->validateSurgicalHistory($this->surgicalStoreRules());

        $data = new CreateSurgicalHistoryData(
            patientUserId: $this->patient->user_id,
            surgeryName: trim((string) $this->form_surgery_name),
            surgeryDate: $this->emptyToNull($this->form_surgery_date),
            hospital: $this->emptyToNull($this->form_hospital),
            surgeon: $this->emptyToNull($this->form_surgeon),
            notes: $this->emptyToNull($this->form_surgical_notes),
        );

        try {
            app(CreateSurgicalHistoryAction::class)->execute($data);
        } catch (ClinicalHistoryRequiredFieldException $exception) {
            $this->notifyError($exception->getMessage());

            return;
        }

        $this->completeInlineAddForm();
        $this->reloadSurgicalSection();
        $this->notifySuccess('Surgical history record added.');
    }

    public function editSurgical(int $id): void
    {
        $this->authorize('update', $this->patient);

        $record = $this->findOwnedSurgicalRecord($id);
        if (! $record instanceof SurgicalHistory) {
            $this->notifyError('Record not found.');

            return;
        }

        $this->surgicalEditingId = $id;
        $this->showAddForm = false;
        $this->editingId = null;
        $this->deletingId = null;
        $this->rehabEditingId = null;
        $this->rehabDeletingId = null;
        $this->surgicalDeletingId = null;
        $this->clearDocumentUiState();
        $this->clearMedicationUiState();
        $this->editingSleepPattern = false;
        $this->editForm_surgery_name = $record->surgery_name;
        $this->editForm_surgery_date = $record->surgery_date?->format('Y-m-d');
        $this->editForm_hospital = $record->hospital;
        $this->editForm_surgeon = $record->surgeon;
        $this->editForm_surgical_notes = $record->notes;
    }

    public function cancelEditSurgical(): void
    {
        $this->surgicalEditingId = null;
    }

    public function updateSurgical(): void
    {
        $this->authorize('update', $this->patient);

        $this->validateSurgicalHistory($this->surgicalUpdateRules());

        $record = $this->findOwnedSurgicalRecord((int) $this->surgicalEditingId);
        if (! $record instanceof SurgicalHistory) {
            $this->notifyError('Record not found.');

            return;
        }

        $data = new UpdateSurgicalHistoryData(
            surgeryName: trim((string) $this->editForm_surgery_name),
            surgeryDate: $this->emptyToNull($this->editForm_surgery_date),
            hospital: $this->emptyToNull($this->editForm_hospital),
            surgeon: $this->emptyToNull($this->editForm_surgeon),
            notes: $this->emptyToNull($this->editForm_surgical_notes),
        );

        try {
            app(UpdateSurgicalHistoryAction::class)->execute($record, $data);
        } catch (ClinicalHistoryRequiredFieldException $exception) {
            $this->notifyError($exception->getMessage());

            return;
        }

        $this->surgicalEditingId = null;
        $this->reloadSurgicalSection();
        $this->notifySuccess('Surgical history updated.');
    }

    public function confirmDeleteSurgical(int $id): void
    {
        $this->authorize('update', $this->patient);
        $this->surgicalDeletingId = $id;
        $this->surgicalEditingId = null;
        $this->editingId = null;
        $this->deletingId = null;
        $this->rehabEditingId = null;
        $this->rehabDeletingId = null;
        $this->clearDocumentUiState();
        $this->clearMedicationUiState();
        $this->editingSleepPattern = false;
        $this->showAddForm = false;
    }

    public function cancelDeleteSurgical(): void
    {
        $this->surgicalDeletingId = null;
    }

    public function deleteSurgical(): void
    {
        $this->authorize('update', $this->patient);

        $record = $this->findOwnedSurgicalRecord((int) $this->surgicalDeletingId);
        if (! $record instanceof SurgicalHistory) {
            $this->notifyError('Record not found.');

            return;
        }

        app(DeleteSurgicalHistoryAction::class)->execute($record);

        $this->surgicalDeletingId = null;
        $this->reloadSurgicalSection();
        $this->notifySuccess('Surgical history record deleted.');
    }

    /**
     * @return list<string>
     */
    public function documentCategories(): array
    {
        return self::DOCUMENT_CATEGORIES;
    }

    public function documentFileNameMaxLength(): int
    {
        return self::FILE_NAME_MAX_LENGTH;
    }

    public function formatFileNamePreview(?string $fileName): string
    {
        if (! filled($fileName)) {
            return 'Unknown';
        }

        return Str::limit((string) $fileName, self::TABLE_FILE_NAME_PREVIEW_LENGTH);
    }

    public function formatCategoryPreview(?string $category): string
    {
        if (! filled($category)) {
            return '';
        }

        return Str::limit((string) $category, self::TABLE_CATEGORY_PREVIEW_LENGTH);
    }

    public function isFileNameTruncated(?string $fileName): bool
    {
        if (! filled($fileName)) {
            return false;
        }

        return mb_strlen((string) $fileName) > self::TABLE_FILE_NAME_PREVIEW_LENGTH;
    }

    public function isCategoryTruncated(?string $category): bool
    {
        if (! filled($category)) {
            return false;
        }

        return mb_strlen((string) $category) > self::TABLE_CATEGORY_PREVIEW_LENGTH;
    }

    public function openUploadForm(): void
    {
        $this->authorize('update', $this->patient);

        $this->showUploadForm = true;
        $this->uploadCategory = null;
        $this->uploadFile = null;
        $this->editingDocumentId = null;
        $this->deletingDocumentId = null;
        $this->clearClinicalEditState();
    }

    public function cancelUpload(): void
    {
        $this->showUploadForm = false;
        $this->uploadCategory = null;
        $this->uploadFile = null;
        $this->resetValidation(['uploadFile', 'uploadCategory']);
    }

    public function uploadDocument(): void
    {
        $this->authorize('update', $this->patient);
        $this->authorize('create', FileUsage::class);

        $this->validateDocument([
            'uploadFile' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:20480'],
            'uploadCategory' => ['nullable', 'string', 'max:100', Rule::in(self::DOCUMENT_CATEGORIES)],
        ], [
            'uploadFile.required' => 'Please choose a file to upload.',
            'uploadFile.mimes' => 'Only PDF, JPG, PNG, and WEBP files are allowed.',
            'uploadFile.max' => 'File size may not exceed 20MB.',
            'uploadCategory.in' => 'Please select a valid category.',
        ]);

        if (! $this->uploadFile instanceof TemporaryUploadedFile) {
            $this->notifyError('Please wait for the file to finish processing, then try again.');
            $this->addError('uploadFile', 'Please wait for the file to finish processing, then try again.');

            return;
        }

        $therapistProfile = auth()->user()?->therapistProfile;
        if ($therapistProfile === null) {
            abort(403);
        }

        try {
            app(UploadPatientDocumentFileAction::class)->execute(
                file: $this->uploadFile,
                therapistProfileId: (int) $therapistProfile->id,
                patientId: (int) $this->patient->id,
                category: $this->uploadCategory ?? '',
                uploadedBy: (int) auth()->id(),
            );

            $this->reset('uploadFile', 'uploadCategory');
            $this->showUploadForm = false;
            $this->documentsPage = 1;
            $this->loadDocuments();
            $this->dispatch('mh-upload-saved');
            $this->notifySuccess('Document uploaded successfully.');
        } catch (StorageQuotaExceededException $exception) {
            $this->notifyError($exception->getMessage());
        } catch (UploadRateLimitException $exception) {
            $this->notifyError($exception->getMessage());
        } catch (\InvalidArgumentException $exception) {
            $this->notifyError($exception->getMessage());
            $this->addError('uploadFile', $exception->getMessage());
        }
    }

    public function downloadDocument(int $documentId): mixed
    {
        $this->authorize('view', $this->patient);

        $document = $this->findOwnedDocument($documentId);
        if (! $document instanceof PatientDocument) {
            $this->notifyError('Document not found.');

            return null;
        }

        try {
            $signedUrl = app(DownloadPatientDocumentAction::class)->execute($document);
        } catch (PatientDocumentFileNotFoundException) {
            $this->notifyError('This file could not be found. It may have been removed from storage.');

            return null;
        }

        return redirect()->away($signedUrl);
    }

    public function startEditDocument(int $documentId): void
    {
        $this->authorize('update', $this->patient);

        $document = $this->findOwnedDocument($documentId);
        if (! $document instanceof PatientDocument) {
            $this->notifyError('Document not found.');

            return;
        }

        $this->deletingDocumentId = null;
        $this->showUploadForm = false;
        $this->clearClinicalEditState();

        $pathInfo = pathinfo($document->file_name);
        $this->editFileName = $pathInfo['filename'] ?? $document->file_name;
        $this->editFileExtension = isset($pathInfo['extension']) && $pathInfo['extension'] !== ''
            ? '.'.$pathInfo['extension']
            : '';
        $this->editCategory = $document->category;
        $this->editingDocumentId = $documentId;

        $this->resetValidation();
    }

    public function cancelEditDocument(): void
    {
        $this->editingDocumentId = null;
        $this->editFileName = '';
        $this->editFileExtension = '';
        $this->editCategory = null;
        $this->resetValidation();
    }

    public function saveDocumentEdit(): void
    {
        $this->authorize('update', $this->patient);

        if ($this->editingDocumentId === null) {
            $this->notifyError('Document not found.');

            return;
        }

        $document = $this->findOwnedDocument($this->editingDocumentId);
        if (! $document instanceof PatientDocument) {
            $this->notifyError('Document not found.');

            return;
        }

        $this->validateDocument([
            'editFileName' => [
                'required',
                'string',
                'min:1',
                'max:'.self::FILE_NAME_MAX_LENGTH,
                'regex:/^[^\/\\\\.]+$/',
            ],
            'editCategory' => [
                'nullable',
                'string',
                Rule::in(self::DOCUMENT_CATEGORIES),
            ],
        ], [
            'editFileName.required' => 'File name cannot be empty.',
            'editFileName.max' => 'File name may not exceed '.self::FILE_NAME_MAX_LENGTH.' characters.',
            'editFileName.regex' => 'File name cannot contain dots, slashes, or path separators.',
            'editCategory.in' => 'Please select a valid category.',
        ]);

        app(UpdatePatientDocumentAction::class)->execute(
            documentId: $this->editingDocumentId,
            fileName: trim($this->editFileName).$this->editFileExtension,
            category: $this->editCategory !== '' && $this->editCategory !== null
                ? $this->editCategory
                : null,
        );

        $this->cancelEditDocument();
        $this->loadDocuments();
        $this->notifySuccess('Document updated.');
    }

    public function confirmDeleteDocument(int $id): void
    {
        $this->authorize('update', $this->patient);

        $this->cancelEditDocument();
        $this->showUploadForm = false;
        $this->clearClinicalEditState();
        $this->deletingDocumentId = $id;
    }

    public function cancelDeleteDocument(): void
    {
        $this->deletingDocumentId = null;
    }

    public function deleteDocument(int $documentId): void
    {
        $this->authorize('update', $this->patient);

        $document = $this->findOwnedDocument($documentId);
        if (! $document instanceof PatientDocument) {
            $this->notifyError('Document not found.');

            return;
        }

        $fileUsage = FileUsage::query()->where('file_path', $document->file_path)->first();
        if ($fileUsage instanceof FileUsage) {
            $this->authorize('delete', $fileUsage);
        }

        $therapistProfile = auth()->user()?->therapistProfile;
        if ($therapistProfile === null) {
            abort(403);
        }

        try {
            app(DeletePatientDocumentAction::class)->execute(
                documentId: $documentId,
                therapistProfileId: (int) $therapistProfile->id,
            );

            $this->deletingDocumentId = null;
            $this->loadDocuments();
            $this->notifySuccess('Document deleted.');
        } catch (ModelNotFoundException) {
            $this->notifyError('Document not found.');
        }
    }

    public function sinceDateMax(): string
    {
        return now()->format('Y-m-d');
    }

    public function formatSince(MedicalHistory $record): string
    {
        return $record->since?->format('d M Y') ?? '—';
    }

    public function gotoChronicPage(int $page): void
    {
        $this->chronicPage = max(1, min($page, $this->chronicLastPage));
        $this->loadChronicPage();
    }

    public function gotoAllergyPage(int $page): void
    {
        $this->allergyPage = max(1, min($page, $this->allergyLastPage));
        $this->loadAllergyPage();
    }

    public function gotoRehabPage(int $page): void
    {
        $this->rehabPage = max(1, min($page, $this->rehabLastPage));
        $this->loadRehabPage();
    }

    public function gotoSurgicalPage(int $page): void
    {
        $this->surgicalPage = max(1, min($page, $this->surgicalLastPage));
        $this->loadSurgicalPage();
    }

    public function gotoDocumentsPage(int $page): void
    {
        $this->documentsPage = max(1, min($page, $this->documentsLastPage));
        $this->loadDocumentsPage();
    }

    private function refreshSectionCounts(): void
    {
        $userId = $this->patient->user_id;

        $this->chronicTotal = app(IMedicalHistoryService::class)->countChronicForPatient($userId);
        $this->allergyTotal = app(IMedicalHistoryService::class)->countAllergiesForPatient($userId);
        $this->rehabTotal = app(IRehabilitationService::class)->countForPatient($userId);
        $this->surgicalTotal = app(ISurgicalHistoryService::class)->countForPatient($userId);
    }

    private function loadChronicPage(): void
    {
        $this->chronicRecords = app(IMedicalHistoryService::class)
            ->paginateChronicForPatient(
                $this->patient->user_id,
                $this->effectiveChronicPage,
                $this->chronicPerPage,
            );
    }

    private function loadAllergyPage(): void
    {
        $this->allergyRecords = app(IMedicalHistoryService::class)
            ->paginateAllergiesForPatient(
                $this->patient->user_id,
                $this->effectiveAllergyPage,
                $this->allergyPerPage,
            );
    }

    private function loadRehabPage(): void
    {
        $this->rehabRecords = app(IRehabilitationService::class)
            ->paginateForPatient(
                $this->patient->user_id,
                $this->effectiveRehabPage,
                $this->rehabPerPage,
            );
    }

    private function loadSurgicalPage(): void
    {
        $this->surgicalRecords = app(ISurgicalHistoryService::class)
            ->paginateForPatient(
                $this->patient->user_id,
                $this->effectiveSurgicalPage,
                $this->surgicalPerPage,
            );
    }

    private function loadDocumentsPage(): void
    {
        $this->documents = app(IPatientDocumentService::class)
            ->paginateForPatient(
                (int) $this->patient->user_id,
                $this->effectiveDocumentsPage,
                $this->documentsPerPage,
            );
        $this->loadedSections['documents'] = true;
    }

    private function reloadDocumentsSection(): void
    {
        $this->documentTotal = app(IPatientDocumentService::class)
            ->countForPatient((int) $this->patient->user_id);
        $this->loadDocumentsPage();
    }

    private function reloadChronicSection(): void
    {
        $this->chronicTotal = app(IMedicalHistoryService::class)
            ->countChronicForPatient($this->patient->user_id);
        $this->loadChronicPage();
    }

    private function reloadAllergySection(): void
    {
        $this->allergyTotal = app(IMedicalHistoryService::class)
            ->countAllergiesForPatient($this->patient->user_id);
        $this->loadAllergyPage();
    }

    private function reloadRehabSection(): void
    {
        $this->rehabTotal = app(IRehabilitationService::class)
            ->countForPatient($this->patient->user_id);

        if (($this->loadedSections['rehab'] ?? false) === true) {
            $this->loadRehabPage();
        }
    }

    private function reloadSurgicalSection(): void
    {
        $this->surgicalTotal = app(ISurgicalHistoryService::class)
            ->countForPatient($this->patient->user_id);

        if (($this->loadedSections['surgical'] ?? false) === true) {
            $this->loadSurgicalPage();
        }
    }

    private function focusChronicPageForRecord(int $recordId): void
    {
        $this->chronicPage = app(IMedicalHistoryService::class)
            ->findChronicPageForPatient(
                $this->patient->user_id,
                $recordId,
                $this->chronicPerPage,
            );
        $this->loadChronicPage();
    }

    private function focusAllergyPageForRecord(int $recordId): void
    {
        $this->allergyPage = app(IMedicalHistoryService::class)
            ->findAllergyPageForPatient(
                $this->patient->user_id,
                $recordId,
                $this->allergyPerPage,
            );
        $this->loadAllergyPage();
    }

    private function completeInlineAddForm(): void
    {
        $this->showAddForm = false;
        $this->resetAddForm();
        $this->dispatch('mh-add-saved');
    }

    private function finishSave(string $message, string $section): void
    {
        $this->completeInlineAddForm();

        if ($section === 'chronic') {
            $this->reloadChronicSection();
            $this->chronicPage = $this->chronicLastPage;
            $this->loadChronicPage();
        } else {
            $this->reloadAllergySection();
            $this->allergyPage = $this->allergyLastPage;
            $this->loadAllergyPage();
        }

        $this->notifySuccess($message);
    }

    /**
     * @param  array<string, array<int, mixed>>  $rules
     * @param  array<string, string>  $messages
     */
    private function validateMedicalHistory(array $rules, array $messages): void
    {
        try {
            $this->validate($rules, $messages);
        } catch (ValidationException $exception) {
            $this->notifyValidationFailure($exception);

            throw $exception;
        }
    }

    private function notifySuccess(string $message): void
    {
        Notification::make()
            ->title($message)
            ->success()
            ->send();
    }

    private function notifyError(string $message): void
    {
        Notification::make()
            ->title($message)
            ->danger()
            ->send();
    }

    private function notifyValidationFailure(ValidationException $exception): void
    {
        $messages = collect($exception->errors())
            ->flatten()
            ->take(3)
            ->implode("\n");

        Notification::make()
            ->title('Please fix the highlighted fields')
            ->body($messages !== '' ? $messages : null)
            ->danger()
            ->send();
    }

    private function findOwnedRecord(int $id): ?MedicalHistory
    {
        $record = app(IMedicalHistoryService::class)->findById($id);
        if (! $record instanceof MedicalHistory || $record->user_id !== $this->patient->user_id) {
            return null;
        }

        return $record;
    }

    private function findOwnedRehabRecord(int $id): ?PreviousRehabilation
    {
        $record = app(IRehabilitationService::class)->findById($id);
        if (! $record instanceof PreviousRehabilation || $record->user_id !== $this->patient->user_id) {
            return null;
        }

        return $record;
    }

    private function findOwnedSurgicalRecord(int $id): ?SurgicalHistory
    {
        $record = app(ISurgicalHistoryService::class)->findById($id);
        if (! $record instanceof SurgicalHistory || $record->user_id !== $this->patient->user_id) {
            return null;
        }

        return $record;
    }

    private function findOwnedDocument(int $documentId): ?PatientDocument
    {
        $document = app(IPatientDocumentService::class)->findById($documentId);
        if (! $document instanceof PatientDocument || $document->user_id !== $this->patient->user_id) {
            return null;
        }

        return $document;
    }

    private function clearDocumentUiState(): void
    {
        $this->showUploadForm = false;
        $this->uploadCategory = null;
        $this->uploadFile = null;
        $this->editingDocumentId = null;
        $this->deletingDocumentId = null;
        $this->editFileName = '';
        $this->editFileExtension = '';
        $this->editCategory = null;
    }

    private function clearMedicationUiState(): void
    {
        $this->showAddMedication = false;
        $this->editingMedicationId = null;
        $this->deletingMedicationId = null;
    }

    private function clearClinicalEditState(): void
    {
        $this->showAddForm = false;
        $this->editingId = null;
        $this->deletingId = null;
        $this->rehabEditingId = null;
        $this->rehabDeletingId = null;
        $this->surgicalEditingId = null;
        $this->surgicalDeletingId = null;
        $this->editingSleepPattern = false;
        $this->clearMedicationUiState();
        $this->resetAddForm();
    }

    /**
     * @param  array<string, array<int, mixed>>  $rules
     * @param  array<string, string>  $messages
     */
    private function validateDocument(array $rules, array $messages = []): void
    {
        try {
            $this->validate($rules, $messages);
        } catch (ValidationException $exception) {
            $this->notifyValidationFailure($exception);

            throw $exception;
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function surgicalStoreRules(): array
    {
        return [
            'form_surgery_name' => ['required', 'string', 'max:'.self::SURGICAL_NAME_MAX_LENGTH],
            'form_surgery_date' => ['nullable', 'date', 'before_or_equal:today'],
            'form_hospital' => ['nullable', 'string', 'max:'.self::SURGICAL_HOSPITAL_MAX_LENGTH],
            'form_surgeon' => ['nullable', 'string', 'max:'.self::SURGICAL_SURGEON_MAX_LENGTH],
            'form_surgical_notes' => ['nullable', 'string', 'max:'.self::SURGICAL_NOTES_MAX_LENGTH],
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function surgicalUpdateRules(): array
    {
        return [
            'editForm_surgery_name' => ['required', 'string', 'max:'.self::SURGICAL_NAME_MAX_LENGTH],
            'editForm_surgery_date' => ['nullable', 'date', 'before_or_equal:today'],
            'editForm_hospital' => ['nullable', 'string', 'max:'.self::SURGICAL_HOSPITAL_MAX_LENGTH],
            'editForm_surgeon' => ['nullable', 'string', 'max:'.self::SURGICAL_SURGEON_MAX_LENGTH],
            'editForm_surgical_notes' => ['nullable', 'string', 'max:'.self::SURGICAL_NOTES_MAX_LENGTH],
        ];
    }

    /**
     * @param  array<string, array<int, mixed>>  $rules
     */
    private function validateSurgicalHistory(array $rules): void
    {
        try {
            $this->validate($rules, $this->surgicalValidationMessages());
        } catch (ValidationException $exception) {
            $this->notifyValidationFailure($exception);

            throw $exception;
        }
    }

    /**
     * @return array<string, string>
     */
    private function surgicalValidationMessages(): array
    {
        return [
            'form_surgery_name.required' => 'Surgery name is required.',
            'form_surgery_name.max' => 'Surgery name may not exceed '.self::SURGICAL_NAME_MAX_LENGTH.' characters.',
            'editForm_surgery_name.required' => 'Surgery name is required.',
            'editForm_surgery_name.max' => 'Surgery name may not exceed '.self::SURGICAL_NAME_MAX_LENGTH.' characters.',
            'form_surgery_date.before_or_equal' => 'Surgery date cannot be in the future.',
            'editForm_surgery_date.before_or_equal' => 'Surgery date cannot be in the future.',
            'form_hospital.max' => 'Hospital may not exceed '.self::SURGICAL_HOSPITAL_MAX_LENGTH.' characters.',
            'editForm_hospital.max' => 'Hospital may not exceed '.self::SURGICAL_HOSPITAL_MAX_LENGTH.' characters.',
            'form_surgeon.max' => 'Surgeon may not exceed '.self::SURGICAL_SURGEON_MAX_LENGTH.' characters.',
            'editForm_surgeon.max' => 'Surgeon may not exceed '.self::SURGICAL_SURGEON_MAX_LENGTH.' characters.',
            'form_surgical_notes.max' => 'Notes may not exceed '.self::SURGICAL_NOTES_MAX_LENGTH.' characters.',
            'editForm_surgical_notes.max' => 'Notes may not exceed '.self::SURGICAL_NOTES_MAX_LENGTH.' characters.',
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function rehabStoreRules(): array
    {
        return [
            'form_condition' => ['required', 'string', 'max:'.self::REHAB_CONDITION_MAX_LENGTH],
            'form_treatment_type' => ['nullable', 'string', 'max:'.self::REHAB_TREATMENT_TYPE_MAX_LENGTH],
            'form_duration' => ['nullable', 'string', 'max:'.self::REHAB_DURATION_MAX_LENGTH],
            'form_clinic' => ['nullable', 'string', 'max:'.self::REHAB_CLINIC_MAX_LENGTH],
            'form_rehab_notes' => ['nullable', 'string', 'max:'.self::REHAB_NOTES_MAX_LENGTH],
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function rehabUpdateRules(): array
    {
        return [
            'editForm_condition' => ['required', 'string', 'max:'.self::REHAB_CONDITION_MAX_LENGTH],
            'editForm_treatment_type' => ['nullable', 'string', 'max:'.self::REHAB_TREATMENT_TYPE_MAX_LENGTH],
            'editForm_duration' => ['nullable', 'string', 'max:'.self::REHAB_DURATION_MAX_LENGTH],
            'editForm_clinic' => ['nullable', 'string', 'max:'.self::REHAB_CLINIC_MAX_LENGTH],
            'editForm_rehab_notes' => ['nullable', 'string', 'max:'.self::REHAB_NOTES_MAX_LENGTH],
        ];
    }

    /**
     * @param  array<string, array<int, mixed>>  $rules
     */
    private function validateRehabilitation(array $rules): void
    {
        try {
            $this->validate($rules, $this->rehabValidationMessages());
        } catch (ValidationException $exception) {
            $this->notifyValidationFailure($exception);

            throw $exception;
        }
    }

    /**
     * @return array<string, string>
     */
    private function rehabValidationMessages(): array
    {
        return [
            'form_condition.required' => 'Condition is required.',
            'form_condition.max' => 'Condition may not exceed '.self::REHAB_CONDITION_MAX_LENGTH.' characters.',
            'editForm_condition.required' => 'Condition is required.',
            'editForm_condition.max' => 'Condition may not exceed '.self::REHAB_CONDITION_MAX_LENGTH.' characters.',
            'form_treatment_type.max' => 'Treatment type may not exceed '.self::REHAB_TREATMENT_TYPE_MAX_LENGTH.' characters.',
            'editForm_treatment_type.max' => 'Treatment type may not exceed '.self::REHAB_TREATMENT_TYPE_MAX_LENGTH.' characters.',
            'form_duration.max' => 'Duration may not exceed '.self::REHAB_DURATION_MAX_LENGTH.' characters.',
            'editForm_duration.max' => 'Duration may not exceed '.self::REHAB_DURATION_MAX_LENGTH.' characters.',
            'form_clinic.max' => 'Clinic / facility may not exceed '.self::REHAB_CLINIC_MAX_LENGTH.' characters.',
            'editForm_clinic.max' => 'Clinic / facility may not exceed '.self::REHAB_CLINIC_MAX_LENGTH.' characters.',
            'form_rehab_notes.max' => 'Notes may not exceed '.self::REHAB_NOTES_MAX_LENGTH.' characters.',
            'editForm_rehab_notes.max' => 'Notes may not exceed '.self::REHAB_NOTES_MAX_LENGTH.' characters.',
        ];
    }

    private function emptyToNull(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
