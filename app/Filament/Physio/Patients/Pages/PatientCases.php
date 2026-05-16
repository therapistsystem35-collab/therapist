<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Pages;

use App\Domains\Injuries\Actions\CreateCaseAction;
use App\Domains\Injuries\DTO\CreateCaseData;
use App\Domains\Injuries\Interface\Services\IInjuryService;
use App\Core\Support\EncryptedId;
use App\Core\Support\Traits\AuthorizesPhysioPatientAccess;
use App\Core\Support\Traits\DecryptsRouteIds;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Models\Patient;
use Filament\Pages\Page;
use Illuminate\Support\Collection;

class PatientCases extends Page
{
    use AuthorizesPhysioPatientAccess;
    use DecryptsRouteIds;

    public string $encryptedPatientId = '';

    public Patient $patient;

    public Collection $cases;

    public bool $showCaseModal = false;

    public string $caseForm_title = '';

    public string $caseForm_body_area = '';

    public ?string $caseForm_severity = null;

    public ?string $caseForm_injury_type = null;

    public ?string $caseForm_cause = null;

    public ?string $caseForm_injury_date = null;

    public ?string $caseForm_diagnose = null;

    public ?string $caseForm_notes = null;

    protected static ?string $slug = 'patients/cases';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.physio.patients.cases.index';

    protected static ?string $title = '';

    protected ?string $heading = '';

    protected ?string $subheading = '';

    public static function canAccess(): bool
    {
        return auth()->user()?->isPhysioTherapist() ?? false;
    }

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $patientId = $this->decryptPatientId();
        $this->encryptedPatientId = EncryptedId::encode($patientId);
        $this->authorizePatientOwnership($patientId);

        $patient = app(IPatientService::class)
            ->findForTherapist($patientId, $this->therapistUserId());

        if (! $patient) {
            abort(404);
        }

        $this->patient = $patient;

        $this->authorize('view', $this->patient);

        $this->loadCases();
    }

    public function loadCases(): void
    {
        $this->cases = app(IInjuryService::class)
            ->listForPatient($this->patient->user_id, (int) auth()->id())
            ->sortBy(function ($case) {
                return match ($case->status) {
                    'active' => 0,
                    'on_hold' => 1,
                    'closed' => 2,
                    default => 3,
                };
            })
            ->values();
    }

    public function openCaseModal(): void
    {
        $this->authorize('update', $this->patient);
        $this->showCaseModal = true;
        $this->resetCaseForm();
    }

    public function closeCaseModal(): void
    {
        $this->showCaseModal = false;
        $this->resetCaseForm();
    }

    public function resetCaseForm(): void
    {
        $this->caseForm_title = '';
        $this->caseForm_body_area = '';
        $this->caseForm_severity = null;
        $this->caseForm_injury_type = null;
        $this->caseForm_cause = null;
        $this->caseForm_injury_date = null;
        $this->caseForm_diagnose = null;
        $this->caseForm_notes = null;
    }

    public function createCase(): void
    {
        $this->authorize('update', $this->patient);

        if ($this->caseForm_severity === '') {
            $this->caseForm_severity = null;
        }

        $this->validate([
            'caseForm_title' => ['required', 'string', 'max:255'],
            'caseForm_body_area' => ['required', 'string', 'max:100'],
            'caseForm_severity' => ['nullable', 'in:mild,moderate,severe'],
            'caseForm_injury_type' => ['nullable', 'string', 'max:255'],
            'caseForm_cause' => ['nullable', 'string', 'max:255'],
            'caseForm_injury_date' => ['nullable', 'date'],
            'caseForm_diagnose' => ['nullable', 'string', 'max:5000'],
            'caseForm_notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $data = new CreateCaseData(
            patientUserId: $this->patient->user_id,
            therapistUserId: (int) auth()->id(),
            title: $this->caseForm_title,
            diagnose: $this->caseForm_diagnose,
            injuryType: $this->caseForm_injury_type,
            bodyArea: $this->caseForm_body_area,
            severity: $this->caseForm_severity,
            cause: $this->caseForm_cause,
            injuryDate: $this->caseForm_injury_date,
            notes: $this->caseForm_notes,
            status: 'active',
        );

        app(CreateCaseAction::class)->execute($data);

        $this->showCaseModal = false;
        $this->resetCaseForm();
        $this->loadCases();
        $this->dispatch('notify', message: 'Case created successfully.');
    }
}
