<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Pages;

use App\Core\Support\Traits\AuthorizesPhysioPatientAccess;
use App\Core\Support\Traits\DecryptsRouteIds;
use App\Domains\Patients\Actions\Patient\UpdatePatientSleepPatternAction;
use App\Domains\Patients\DTO\Patient\UpdatePatientSleepPatternData;
use App\Domains\Patients\Services\MedicalHistoryService;
use App\Domains\Patients\Services\PatientService;
use App\Domains\Patients\Services\RehabilitationService;
use App\Domains\Patients\Services\SurgicalHistoryService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Requests\PatientSleepPatternRules;
use App\Filament\Concerns\NotifiesWithFilament;
use App\Filament\Physio\Concerns\BuildsPhysioPatientBreadcrumbs;
use App\Filament\Physio\Patients\Concerns\ClearsMedicalHistorySiblingUi;
use App\Filament\Physio\Patients\Concerns\ManagesPatientDocuments;
use App\Filament\Physio\Patients\Concerns\ManagesPatientGeneralMedicalHistory;
use App\Filament\Physio\Patients\Concerns\ManagesPatientMedications;
use App\Filament\Physio\Patients\Concerns\ManagesPatientRehabilitation;
use App\Filament\Physio\Patients\Concerns\ManagesPatientSurgicalHistory;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;
use Livewire\WithFileUploads;

class PatientMedicalHistory extends Page
{
    use AuthorizesPhysioPatientAccess;
    use BuildsPhysioPatientBreadcrumbs;
    use ClearsMedicalHistorySiblingUi;
    use DecryptsRouteIds;
    use ManagesPatientDocuments;
    use ManagesPatientGeneralMedicalHistory;
    use ManagesPatientMedications;
    use ManagesPatientRehabilitation;
    use ManagesPatientSurgicalHistory;
    use NotifiesWithFilament;
    use WithFileUploads;

    public const SLEEP_PATTERN_MAX_LENGTH = PatientSleepPatternRules::SLEEP_PATTERN_MAX_LENGTH;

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

    /** @var array<string, bool> */
    public array $loadedSections = [];

    public ?string $loadingSection = null;

    public bool $showAddForm = false;

    public string $activeSection = 'chronic';

    public ?string $sleepPatternForm = null;

    public bool $editingSleepPattern = false;

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $patientId = $this->decryptPatientId();
        $this->encryptedPatientId = $this->encryptedPatientIdFromRequest($patientId);
        $this->authorizePatientOwnership($patientId);

        $patient = app(PatientService::class)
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

        if ($section !== 'documents') {
            $this->dispatch('load-mh-section', section: $section);
        }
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
        $this->dispatch('mh-cancel-add-for-tab', section: $section);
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

    #[On('medical-history-updated')]
    public function handleMedicalHistoryUpdated(?string $section = null): void
    {
        $this->refreshSectionCounts();

        if ($section === 'medications' || $section === null) {
            if (($this->loadedSections['medications'] ?? false) === true) {
                $this->reloadMedicationSection();
            }
        }
    }

    public function sleepPatternMaxLength(): int
    {
        return self::SLEEP_PATTERN_MAX_LENGTH;
    }

    public function saveSleepPattern(): void
    {
        $this->authorize('update', $this->patient);

        try {
            $this->validate(
                PatientSleepPatternRules::rules(),
                PatientSleepPatternRules::messages(),
            );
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
        $this->clearClinicalEditState();
        $this->clearDocumentUiState();
    }

    public function cancelEditSleepPattern(): void
    {
        $this->editingSleepPattern = false;
        $this->sleepPatternForm = $this->patient->sleep_pattern;
        $this->resetValidation(['sleepPatternForm']);
    }

    private function refreshSectionCounts(): void
    {
        $userId = $this->patient->user_id;

        $this->chronicTotal = app(MedicalHistoryService::class)->countChronicForPatient($userId);
        $this->allergyTotal = app(MedicalHistoryService::class)->countAllergiesForPatient($userId);
        $this->rehabTotal = app(RehabilitationService::class)->countForPatient($userId);
        $this->surgicalTotal = app(SurgicalHistoryService::class)->countForPatient($userId);
    }

    private function completeInlineAddForm(): void
    {
        $this->showAddForm = false;
        $this->resetAddForm();
        $this->dispatch('mh-add-saved');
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

    private function emptyToNull(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
