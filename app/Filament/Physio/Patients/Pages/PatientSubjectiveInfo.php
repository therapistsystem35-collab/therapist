<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Pages;

use App\Core\Support\Traits\AuthorizesPhysioPatientAccess;
use App\Core\Support\Traits\DecryptsRouteIds;
use App\Domains\Injuries\Services\InjuryService;
use App\Domains\Patients\Actions\RecordRecentPatientAction;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\PatientService;
use App\Filament\Physio\Concerns\BuildsPhysioPatientBreadcrumbs;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;

class PatientSubjectiveInfo extends Page
{
    use AuthorizesPhysioPatientAccess;
    use BuildsPhysioPatientBreadcrumbs;
    use DecryptsRouteIds;

    public string $encryptedPatientId = '';

    #[Locked]
    public int $patientId = 0;

    /**
     * Overview mounts on first paint; clinical waits for first tab open (B1).
     *
     * @var array{overview: bool, clinical: bool}
     */
    public array $loadedTabs = [
        'overview' => true,
        'clinical' => false,
    ];

    protected static ?string $slug = 'patients/subjective-info';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = '';

    protected ?string $heading = '';

    protected ?string $subheading = '';

    protected string $view = 'filament.physio.patients.folders.subjective-info';

    public static function canAccess(): bool
    {
        return auth()->user()?->isPhysioTherapist() ?? false;
    }

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $patientId = $this->decryptPatientId();
        $this->patientId = $patientId;
        $this->encryptedPatientId = $this->encryptedPatientIdFromRequest($patientId);
        $this->authorizePatientOwnership($patientId);

        $patient = app(PatientService::class)->findForTherapist($patientId, (int) auth()->id());
        if ($patient === null) {
            abort(404);
        }

        $this->authorize('view', $patient);
        app(RecordRecentPatientAction::class)->execute($this->therapistUserId(), $patientId);
    }

    public function loadTab(string $tab): void
    {
        if (! in_array($tab, ['overview', 'clinical'], true)) {
            return;
        }

        if (($this->loadedTabs[$tab] ?? false) === true) {
            return;
        }

        $this->loadedTabs[$tab] = true;
    }

    public function getPatientProperty(): ?Patient
    {
        if ($this->patientId <= 0) {
            return null;
        }

        $patient = app(PatientService::class)->findForTherapist($this->patientId, $this->therapistUserId());
        if ($patient !== null) {
            $patient->loadMissing('user');
        }

        return $patient;
    }

    /**
     * @return list<array{label: string, url: string|null}>
     */
    public function getPageBreadcrumbItems(): array
    {
        $patient = $this->patient;
        if ($patient === null) {
            return [
                ['label' => 'Patients', 'url' => null],
                ['label' => 'Subjective Info', 'url' => null],
            ];
        }

        return $this->patientSectionPageBreadcrumbItems(
            $patient,
            $this->encryptedPatientId,
            'Subjective Info',
        );
    }

    public function getTitle(): string
    {
        return '';
    }

    public function getCasesProperty(): Collection
    {
        $patient = $this->patient;
        if ($patient === null) {
            return new Collection;
        }

        return app(InjuryService::class)
            ->listForPatient((int) $patient->user_id, (int) auth()->id());
    }
}
