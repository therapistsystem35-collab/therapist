<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Pages;

use App\Core\Support\Traits\AuthorizesPhysioPatientAccess;
use App\Core\Support\Traits\DecryptsRouteIds;
use App\Domains\Patients\Actions\Patient\SetPatientAppointmentRemindersAction;
use App\Domains\Patients\Actions\Patient\UnlinkPatientFromTherapistAction;
use App\Domains\Patients\Actions\RecordRecentPatientAction;
use App\Domains\Patients\DTO\Patient\SetPatientAppointmentRemindersData;
use App\Domains\Patients\Exceptions\PatientHasClaimedAccountException;
use App\Domains\Patients\Exceptions\PatientHasClinicalDataException;
use App\Domains\Patients\Exceptions\PatientRemindersTurnedOffByPatientException;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Repositories\PatientRelationshipGuardRepository;
use App\Domains\Patients\Services\PatientService;
use App\Domains\Templates\Services\FormEntryService;
use App\Filament\Concerns\ManagesPatientPortalActivation;
use App\Filament\Concerns\NotifiesWithFilament;
use App\Filament\Physio\Concerns\BuildsPhysioPatientBreadcrumbs;
use App\Filament\Physio\Pages\PatientsList;
use App\Filament\Physio\Patients\Concerns\ManagesPatientAppointmentBooking;
use App\Filament\Physio\Patients\Concerns\ManagesPatientCasesList;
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

        $patient = app(PatientService::class)->findForTherapist($patientId, (int) auth()->id());

        if ($patient === null) {
            abort(404);
        }

        $this->authorize('view', $patient);
        app(RecordRecentPatientAction::class)->execute($this->therapistUserId(), $patientId);

        $this->assessmentsCount = app(FormEntryService::class)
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

        return app(PatientService::class)->findForTherapist($patientId, $this->therapistUserId());
    }

    public function getRemindersEnabledProperty(): bool
    {
        return (bool) ($this->patient?->appointment_reminders_enabled ?? true);
    }

    /**
     * Who turned reminders off, when it was the patient or a guardian and so
     * the therapist cannot turn them back on. Null otherwise.
     */
    public function getRemindersLockedByProperty(): ?string
    {
        $patient = $this->patient;

        if ($patient === null || (bool) $patient->appointment_reminders_enabled) {
            return null;
        }

        $by = (string) $patient->appointment_reminders_disabled_by;

        return in_array($by, [SetPatientAppointmentRemindersAction::SOURCE_PATIENT, SetPatientAppointmentRemindersAction::SOURCE_GUARDIAN], true)
            ? $by
            : null;
    }

    public function setAppointmentReminders(bool $enabled): void
    {
        $patientId = $this->resolvePatientId();
        $this->authorizePatientOwnership($patientId);

        $patient = $this->patient;
        if ($patient === null) {
            abort(404);
        }

        $this->authorize('update', $patient);

        try {
            app(SetPatientAppointmentRemindersAction::class)->execute(
                new SetPatientAppointmentRemindersData($patientId, $this->therapistUserId(), $enabled),
            );
        } catch (PatientRemindersTurnedOffByPatientException $exception) {
            $this->notifyError($exception->getMessage());

            return;
        }

        // Both the service memo and the computed `patient` are cached for the request; drop them so the re-render sees the new state.
        app(PatientService::class)->forgetFindForTherapistMemo($patientId, $this->therapistUserId());
        unset($this->patient);

        $this->notifySuccess($enabled
            ? 'Appointment reminders are back on for upcoming appointments.'
            : 'Appointment reminders are off. Scheduled reminders were cancelled.');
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
            app(PatientRelationshipGuardRepository::class)->assertUnlinkAllowed($patientId);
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
            app(PatientRelationshipGuardRepository::class)->assertUnlinkAllowed($patientId);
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
        return ($this->patient?->fullName() ?? '') ?: 'Patient';
    }
}
