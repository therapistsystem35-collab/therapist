<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Pages;

use App\Core\Support\Traits\AuthorizesPhysioPatientAccess;
use App\Core\Support\Traits\DecryptsRouteIds;
use App\Domains\Patients\Actions\Patient\UnlinkPatientFromTherapistAction;
use App\Domains\Patients\Exceptions\PatientHasClaimedAccountException;
use App\Domains\Patients\Exceptions\PatientHasClinicalDataException;
use App\Domains\Patients\Interface\Repositories\IPatientRepository;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Presenters\PatientPresenter;
use App\Domains\Templates\Interface\Services\IFormEntryService;
use App\Filament\Concerns\ManagesPatientPortalActivation;
use App\Filament\Concerns\NotifiesWithFilament;
use App\Filament\Physio\Concerns\BuildsPhysioPatientBreadcrumbs;
use App\Filament\Physio\Pages\PatientsList;
use App\Filament\Physio\Patients\Concerns\ManagesPatientAppointmentBooking;
use App\Filament\Physio\Patients\Concerns\ManagesPatientCasesList;
use App\Filament\Physio\Patients\Support\PatientFolderStore;
use Filament\Pages\Page;
use Livewire\Attributes\Locked;

class PatientProfile extends Page
{
    use AuthorizesPhysioPatientAccess;
    use BuildsPhysioPatientBreadcrumbs;
    use DecryptsRouteIds;
    use ManagesPatientAppointmentBooking;
    use ManagesPatientCasesList;
    use ManagesPatientPortalActivation;
    use NotifiesWithFilament;

    public string $encryptedPatientId = '';

    #[Locked]
    public int $patientId = 0;

    public int $assessmentsCount = 0;

    /** @var list<array<string, mixed>> */
    public array $folders = [];

    public bool $showUnlinkBlockedModal = false;

    public string $unlinkBlockedMessage = '';

    /** @var list<string> */
    public array $unlinkBlockedReasons = [];

    protected static ?string $navigationLabel = null;

    protected static ?string $slug = 'patients/profile';

    protected static bool $shouldRegisterNavigation = false;

    protected ?string $heading = '';

    protected ?string $subheading = '';

    protected string $view = 'filament.physio.patients.profile';

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $patientId = $this->resolvePatientId();
        $this->encryptedPatientId = $this->encryptedPatientIdFromRequest($patientId);
        $this->authorizePatientOwnership($patientId);

        $patient = app(IPatientService::class)->findForTherapist($patientId, (int) auth()->id());

        if ($patient === null) {
            abort(404);
        }

        $this->authorize('view', $patient);

        $this->folders = PatientFolderStore::all($patientId);

        $this->assessmentsCount = app(IFormEntryService::class)
            ->countForPatientUser((int) $patient->user_id);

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

    private function resolvePatientId(): int
    {
        if ($this->patientId <= 0) {
            $this->patientId = $this->decryptPatientId();
        }

        return $this->patientId;
    }

    public function getPatientProperty(): ?Patient
    {
        $patientId = $this->resolvePatientId();
        if ($patientId <= 0) {
            return null;
        }

        return app(IPatientService::class)->findForTherapist($patientId, $this->therapistUserId());
    }

    public function deletePatient(string $confirmText = ''): void
    {
        if ($confirmText !== 'DELETE') {
            return;
        }

        $patientId = $this->resolvePatientId();
        $this->authorizePatientOwnership($patientId);

        $patient = $this->patient;
        if ($patient === null) {
            abort(404);
        }

        $this->authorize('unlink', $patient);

        try {
            app(UnlinkPatientFromTherapistAction::class)->execute($patientId, $this->therapistUserId());
        } catch (PatientHasClinicalDataException|PatientHasClaimedAccountException $exception) {
            $this->captureUnlinkBlocked($exception);

            return;
        }

        session()->flash('success', 'Patient removed from your list.');

        $this->redirect(PatientsList::getUrl(panel: 'physio'));
    }

    public function prepareDeletePatientModal(): void
    {
        $patientId = $this->resolvePatientId();
        $this->authorizePatientOwnership($patientId);

        try {
            app(IPatientRepository::class)->assertUnlinkAllowed($patientId);
        } catch (PatientHasClinicalDataException|PatientHasClaimedAccountException $exception) {
            $this->captureUnlinkBlocked($exception);

            return;
        }

        $this->showUnlinkBlockedModal = false;
        $this->unlinkBlockedMessage = '';
        $this->unlinkBlockedReasons = [];
    }

    public function getCanRemoveFromListProperty(): bool
    {
        $patientId = $this->resolvePatientId();

        try {
            app(IPatientRepository::class)->assertUnlinkAllowed($patientId);
        } catch (PatientHasClinicalDataException|PatientHasClaimedAccountException) {
            return false;
        }

        return true;
    }

    public function closeUnlinkBlockedModal(): void
    {
        $this->showUnlinkBlockedModal = false;
        $this->unlinkBlockedMessage = '';
        $this->unlinkBlockedReasons = [];
    }

    private function captureUnlinkBlocked(
        PatientHasClinicalDataException|PatientHasClaimedAccountException $exception,
    ): void {
        $this->unlinkBlockedMessage = $exception->getMessage();
        $this->unlinkBlockedReasons = $exception instanceof PatientHasClinicalDataException
            ? ($exception->counts?->toReasonItems() ?? [])
            : ['They have an active portal account'];

        if ($this->unlinkBlockedReasons === []) {
            $this->unlinkBlockedReasons = [$this->unlinkBlockedMessage];
        }

        $this->showUnlinkBlockedModal = true;
    }

    public function getPageBreadcrumbItems(): array
    {
        $patient = $this->patient;
        if ($patient === null) {
            return [
                $this->patientsListBreadcrumbItem(),
                ['label' => 'Patient', 'url' => null],
            ];
        }

        return $this->patientProfilePageBreadcrumbItems($patient);
    }

    public function getTitle(): string
    {
        return PatientPresenter::fullName($this->patient) ?: 'Patient';
    }
}
