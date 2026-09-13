<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Pages;

use App\Core\Support\Traits\AuthorizesPhysioPatientAccess;
use App\Core\Support\Traits\DecryptsRouteIds;
use App\Domains\Injuries\Services\InjuryService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\PatientService;
use App\Filament\Concerns\ManagesPatientPortalActivation;
use App\Filament\Concerns\NotifiesWithFilament;
use App\Filament\Physio\Concerns\BuildsPhysioPatientBreadcrumbs;
use App\Filament\Physio\Patients\Concerns\ManagesPatientAppointmentBooking;
use App\Filament\Physio\Patients\Concerns\ManagesSubjectiveClinicalIntake;
use App\Filament\Physio\Patients\Concerns\ManagesSubjectiveOverview;
use App\Filament\Physio\Patients\Concerns\PersistsSubjectiveProfileSection;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;

class PatientSubjectiveInfo extends Page
{
    use AuthorizesPhysioPatientAccess;
    use BuildsPhysioPatientBreadcrumbs;
    use DecryptsRouteIds;
    use ManagesPatientAppointmentBooking;
    use ManagesPatientPortalActivation;
    use ManagesSubjectiveClinicalIntake;
    use ManagesSubjectiveOverview;
    use NotifiesWithFilament;
    use PersistsSubjectiveProfileSection;

    public string $encryptedPatientId = '';

    #[Locked]
    public int $patientId = 0;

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

        $patientId = $this->resolvePatientId();
        $this->encryptedPatientId = $this->encryptedPatientIdFromRequest($patientId);
        $this->authorizePatientOwnership($patientId);

        $patient = app(PatientService::class)->findForTherapist($patientId, (int) auth()->id());
        if ($patient === null) {
            abort(404);
        }

        $this->authorize('view', $patient);
        $this->fillProfileFormFromPatient($patient);
        $this->syncActivationSendPhoneFromPatient();
    }

    protected function resolvePatientForPortalActivation(): ?Patient
    {
        return $this->patient;
    }

    protected function authorizePortalActivationSend(Patient $patient): void
    {
        $this->authorize('update', $patient);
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
