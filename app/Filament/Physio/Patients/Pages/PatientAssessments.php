<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Pages;

use App\Core\Support\EncryptedId;
use App\Core\Support\Traits\AuthorizesPhysioPatientAccess;
use App\Core\Support\Traits\DecryptsRouteIds;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Templates\Actions\CreateFormEntryAction;
use App\Domains\Templates\DTO\CreateFormEntryData;
use App\Domains\Templates\Interface\Services\IFormEntryService;
use App\Domains\Templates\Interface\Services\ITemplateService;
use App\Domains\Templates\Models\FormEntry;
use App\Filament\Concerns\NotifiesWithFilament;
use App\Filament\Physio\Concerns\BuildsPhysioPatientBreadcrumbs;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;

class PatientAssessments extends Page
{
    use AuthorizesPhysioPatientAccess;
    use BuildsPhysioPatientBreadcrumbs;
    use DecryptsRouteIds;
    use NotifiesWithFilament;

    public string $encryptedPatientId = '';

    protected static ?string $slug = 'patients/assessments';

    protected string $view = 'filament.physio.patients.folders.assessments';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = '';

    protected ?string $heading = '';

    protected ?string $subheading = '';

    public static function canAccess(): bool
    {
        return auth()->user()?->isPhysioTherapist() ?? false;
    }

    public Patient $patient;

    /** @var Collection<int, FormEntry> */
    public Collection $patientLevelEntries;

    /** @var Collection<int, FormEntry> */
    public Collection $caseLevelEntries;

    /** @var Collection<int, FormEntry> */
    public Collection $sessionLevelEntries;

    public ?FormEntry $viewingEntry = null;

    public bool $showTemplatePickerModal = false;

    public bool $showFillFormModal = false;

    public ?int $selectedTemplateId = null;

    /**
     * @var array{system: array<int, mixed>, custom: array<int, mixed>}
     */
    public array $templateTemplates = ['system' => [], 'custom' => []];

    /** @var array<int, array<string, mixed>> */
    public array $formFields = [];

    /** @var array<int, string> */
    public array $formAnswers = [];

    public string $fillLevel = 'patient';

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

        $this->loadAllAssessments();
    }

    /**
     * @return list<array{label: string, url: string|null}>
     */
    public function getPageBreadcrumbItems(): array
    {
        return $this->patientSectionPageBreadcrumbItems(
            $this->patient,
            $this->encryptedPatientId,
            'Clinical Notes',
        );
    }

    public function loadAllAssessments(): void
    {
        $this->patientLevelEntries = FormEntry::query()
            ->where('patient_user_id', $this->patient->user_id)
            ->whereNull('injury_id')
            ->whereNull('session_id')
            ->with(['template', 'therapist'])
            ->orderByDesc('filled_at')
            ->get();

        $this->caseLevelEntries = FormEntry::query()
            ->where('patient_user_id', $this->patient->user_id)
            ->whereNotNull('injury_id')
            ->whereNull('session_id')
            ->with(['template', 'therapist', 'injury'])
            ->orderByDesc('filled_at')
            ->get();

        $this->sessionLevelEntries = FormEntry::query()
            ->where('patient_user_id', $this->patient->user_id)
            ->whereNotNull('session_id')
            ->with(['template', 'therapist', 'session'])
            ->orderByDesc('filled_at')
            ->get();
    }

    public function viewEntry(int $entryId): void
    {
        $entry = app(IFormEntryService::class)
            ->findWithAnswers($entryId);

        abort_unless(
            $entry !== null
                && (int) $entry->patient_user_id === (int) $this->patient->user_id,
            403
        );

        $this->viewingEntry = $entry;
    }

    public function closeViewEntry(): void
    {
        $this->viewingEntry = null;
    }

    public function openTemplatePicker(string $level = 'patient'): void
    {
        $this->fillLevel = $level;
        $templates = app(ITemplateService::class)
            ->getAvailableTemplates((int) auth()->id(), $level);
        $this->templateTemplates = [
            'system' => $templates['system'],
            'custom' => $templates['custom'],
        ];
        $this->showTemplatePickerModal = true;
    }

    public function closeTemplatePicker(): void
    {
        $this->showTemplatePickerModal = false;
    }

    public function selectTemplate(int $templateId): void
    {
        $template = app(ITemplateService::class)
            ->findWithFields($templateId);
        if (! $template) {
            return;
        }

        $this->selectedTemplateId = $templateId;
        $this->formFields = $template->fields->toArray();
        $this->formAnswers = $template->fields
            ->mapWithKeys(fn ($field): array => [(int) $field->id => ''])
            ->all();
        $this->showTemplatePickerModal = false;
        $this->showFillFormModal = true;
    }

    public function closeFillForm(): void
    {
        $this->showFillFormModal = false;
        $this->selectedTemplateId = null;
        $this->formFields = [];
        $this->formAnswers = [];
    }

    public function submitAssessment(): void
    {
        if ($this->selectedTemplateId === null) {
            return;
        }

        $data = new CreateFormEntryData(
            templateId: $this->selectedTemplateId,
            therapistId: (int) auth()->id(),
            patientUserId: (int) $this->patient->user_id,
            injuryId: null,
            sessionId: null,
            answers: $this->formAnswers,
        );

        app(CreateFormEntryAction::class)->execute($data);

        $this->closeFillForm();
        $this->loadAllAssessments();
        $this->notifySuccess('Assessment saved.');
    }
}
