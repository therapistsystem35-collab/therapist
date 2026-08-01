<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Pages;

use App\Core\Support\EncryptedId;
use App\Core\Support\Traits\AuthorizesPhysioPatientAccess;
use App\Core\Support\Traits\DecryptsRouteIds;
use App\Domains\Injuries\Interface\Services\IInjuryService;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Templates\Interface\Services\IFormEntryService;
use App\Filament\Concerns\NotifiesWithFilament;
use App\Filament\Physio\Concerns\BuildsPhysioPatientBreadcrumbs;
use App\Filament\Physio\Patients\Concerns\GuardsClosedPhysioCase;
use App\Filament\Physio\Patients\Concerns\ManagesAssignedTemplates;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Livewire\Attributes\Locked;

class PatientCaseTemplates extends Page
{
    use AuthorizesPhysioPatientAccess;
    use BuildsPhysioPatientBreadcrumbs;
    use DecryptsRouteIds;
    use GuardsClosedPhysioCase;
    use ManagesAssignedTemplates;
    use NotifiesWithFilament;

    public string $encryptedPatientId = '';

    public string $encryptedCaseId = '';

    public bool $autoOpenAssign = false;

    #[Locked]
    public int $patientId = 0;

    #[Locked]
    public int $caseId = 0;

    protected static ?string $slug = 'patients/case-templates';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.physio.patients.cases.templates';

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
        $caseId = $this->decryptCaseId();

        $this->encryptedPatientId = $this->encryptedPatientIdFromRequest($patientId);
        $this->encryptedCaseId = EncryptedId::encode($caseId);

        $this->authorizePatientOwnership($patientId);

        $patient = app(IPatientService::class)
            ->findForTherapist($patientId, $this->therapistUserId());

        if (! $patient) {
            abort(404);
        }

        $this->authorizeCaseBelongsToPatient($caseId, (int) $patient->user_id);

        $case = app(IInjuryService::class)
            ->findForPatient($caseId, $patient->user_id);

        if (! $case) {
            abort(404);
        }

        $this->patientId = (int) $patient->id;
        $this->caseId = (int) $case->id;

        $this->initializeAssignedTemplateSupport();

        $this->autoOpenAssign = request()->query('action') === 'assign'
            && $case->status !== 'closed';
    }

    protected function templateAssignmentContext(): string
    {
        return 'case';
    }

    protected function templateAssignmentTargetId(): int
    {
        return $this->caseId;
    }

    protected function assignedTemplatesList(): EloquentCollection
    {
        if ($this->caseId <= 0) {
            return new EloquentCollection;
        }

        return app(IFormEntryService::class)->listForCase($this->caseId);
    }

    public function getPatientProperty(): ?Patient
    {
        if ($this->patientId <= 0) {
            return null;
        }

        return app(IPatientService::class)
            ->findForTherapist($this->patientId, $this->therapistUserId());
    }

    public function getCaseProperty(): ?Injury
    {
        if ($this->caseId <= 0 || $this->patientId <= 0) {
            return null;
        }

        $patient = $this->patient;
        if ($patient === null) {
            return null;
        }

        return app(IInjuryService::class)
            ->findForPatient($this->caseId, (int) $patient->user_id);
    }

    /**
     * @return list<array{label: string, url: string|null}>
     */
    public function getPageBreadcrumbItems(): array
    {
        $patient = $this->patient;
        $case = $this->case;
        if ($patient === null || $case === null) {
            return [
                $this->patientsListBreadcrumbItem(),
                ['label' => 'Templates', 'url' => null],
            ];
        }

        return $this->patientCaseSectionPageBreadcrumbItems(
            $patient,
            $case,
            $this->encryptedPatientId,
            $this->encryptedCaseId,
            'Templates',
        );
    }
}
