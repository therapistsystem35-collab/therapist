<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Pages;

use App\Core\Support\Traits\AuthorizesPhysioPatientAccess;
use App\Core\Support\Traits\DecryptsRouteIds;
use App\Domains\Patients\Actions\RecordRecentPatientAction;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Requests\PatientSleepPatternRules;
use App\Domains\Patients\Services\MedicalHistoryService;
use App\Domains\Patients\Services\PatientService;
use App\Domains\Patients\Services\RehabilitationService;
use App\Domains\Patients\Services\SurgicalHistoryService;
use App\Filament\Concerns\NotifiesWithFilament;
use App\Filament\Physio\Concerns\BuildsPhysioPatientBreadcrumbs;
use App\Filament\Physio\Patients\Concerns\ManagesPatientDocuments;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;
use Livewire\WithFileUploads;

class PatientMedicalHistory extends Page
{
    use AuthorizesPhysioPatientAccess;
    use BuildsPhysioPatientBreadcrumbs;
    use DecryptsRouteIds;
    use ManagesPatientDocuments;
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

    /**
     * True once a tab's Livewire island has been mounted this visit.
     * Chronic starts mounted; other islands wait for first tab open (B1).
     *
     * @var array{
     *     chronic: bool,
     *     allergy: bool,
     *     rehab: bool,
     *     surgical: bool,
     *     medications: bool,
     *     documents: bool
     * }
     */
    public array $loadedTabs = [
        'chronic' => true,
        'allergy' => false,
        'rehab' => false,
        'surgical' => false,
        'medications' => false,
        'documents' => false,
    ];

    public ?string $loadingSection = null;

    public string $activeSection = 'chronic';

    /** Tab chip. Server-rendered so a Livewire redraw does not leave Chronic Conditions selected. */
    public string $selectedTab = 'chronic';

    public int $chronicTotal = 0;

    public int $allergyTotal = 0;

    public int $rehabTotal = 0;

    public int $surgicalTotal = 0;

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
        app(RecordRecentPatientAction::class)->execute($this->therapistUserId(), $patientId);

        $this->sleepPatternForm = $patient->sleep_pattern;

        $this->documents = new Collection;

        $this->refreshSectionCounts();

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

        if ($section === 'documents') {
            $this->reloadDocumentsSection();
        }

        $this->loadedSections[$section] = true;
        $this->loadingSection = null;

        if ($section !== 'documents') {
            $this->dispatch('load-mh-section', section: $section);
        }
    }

    /**
     * Mount a medical-history tab island on first visit (TherapistDetails pattern).
     * List data for rehab/surgical/medications loads in the island mount (eagerLoad).
     */
    public function ensureTabMounted(string $tab): void
    {
        if (! in_array($tab, ['chronic', 'allergy', 'rehab', 'surgical', 'medications', 'documents'], true)) {
            return;
        }

        $this->selectedTab = $tab;

        if (($this->loadedTabs[$tab] ?? false) === true) {
            return;
        }

        $this->loadedTabs[$tab] = true;

        if (in_array($tab, ['rehab', 'surgical', 'medications'], true)) {
            $this->loadedSections[$tab] = true;
        }
    }

    public function cancelAddForTabSwitch(string $section): void
    {
        if (in_array($section, ['chronic', 'allergy', 'rehab', 'surgical', 'medications', 'documents'], true)) {
            $this->selectedTab = $section;
        }

        $this->activeSection = $section;
        $this->dispatch('mh-cancel-add-for-tab', section: $section);
    }

    #[On('medical-history-updated')]
    public function handleMedicalHistoryUpdated(?string $section = null): void
    {
        $this->refreshSectionCounts();
    }

    #[On('mh-clinical-ui-started')]
    public function handleClinicalUiStarted(): void
    {
        $this->clearDocumentUiState();
        $this->editingSleepPattern = false;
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

        $updated = app(PatientService::class)->updateSleepPattern(
            $this->patient,
            $this->emptyToNull($this->sleepPatternForm),
        );

        $this->patient = $updated;
        $this->sleepPatternForm = $updated->sleep_pattern;
        $this->editingSleepPattern = false;

        $this->notifySuccess('Sleep pattern saved.');
    }

    public function editSleepPattern(): void
    {
        $this->authorize('update', $this->patient);
        $this->clearClinicalEditState();
        $this->clearDocumentUiState();
        $this->editingSleepPattern = true;
        $this->sleepPatternForm = $this->patient->sleep_pattern;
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

    private function clearClinicalEditState(): void
    {
        $this->editingSleepPattern = false;
        $this->dispatch('mh-clear-clinical-ui');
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
