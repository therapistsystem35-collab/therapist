<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Pages;

use App\Core\Support\Traits\AuthorizesPhysioPatientAccess;
use App\Core\Support\Traits\DecryptsRouteIds;
use App\Domains\Appointments\Actions\CreateAppointmentAction;
use App\Domains\Appointments\DTO\CreateAppointmentData;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Support\AppointmentFieldGuard;
use App\Domains\Patients\Actions\Patient\UnlinkPatientFromTherapistAction;
use App\Domains\Patients\Exceptions\PatientHasClaimedAccountException;
use App\Domains\Patients\Exceptions\PatientHasClinicalDataException;
use App\Domains\Patients\Interface\Repositories\IPatientRepository;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Templates\Models\FormEntry;
use App\Filament\Concerns\ManagesPatientPortalActivation;
use App\Filament\Concerns\NotifiesWithFilament;
use App\Filament\Physio\Concerns\BuildsPhysioPatientBreadcrumbs;
use App\Filament\Physio\Pages\PatientsList;
use App\Filament\Physio\Patients\Concerns\ManagesPatientCasesList;
use App\Filament\Physio\Patients\Support\PatientFolderStore;
use Filament\Pages\Page;
use Livewire\Attributes\Locked;

class PatientProfile extends Page
{
    use AuthorizesPhysioPatientAccess;
    use BuildsPhysioPatientBreadcrumbs;
    use DecryptsRouteIds;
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

    // ─── Appointment booking modal (Pattern A — Alpine open state) ─────────────
    public string $bookingDate = '';

    public string $bookingTime = '09:00';

    public string $bookingTimeHour = '9';

    public string $bookingTimeMinute = '00';

    public string $bookingTimePeriod = 'AM';

    public string $bookingDuration = '45';

    public string $bookingType = 'followup';

    public string $bookingLocationType = 'clinic';

    public string $bookingNotes = '';

    public bool $bookingConflictWarn = false;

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

        $this->assessmentsCount = FormEntry::query()
            ->where('patient_user_id', $patient->user_id)
            ->count();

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

        $this->authorize('update', $patient);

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

    // ─── Appointment booking ─────────────────────────────────────────────────

    public function openBookingPanel(): void
    {
        $this->bookingConflictWarn = false;
        $this->resetValidation();
        $this->resetErrorBag();
        $this->bookingDate = now()->format('Y-m-d');
        $this->populateBookingTimeFields('09:00');
        $this->bookingDuration = '45';
        $this->bookingType = AppointmentType::FollowUp->value;
        $this->bookingLocationType = AppointmentLocationType::Clinic->value;
        $this->bookingNotes = '';
    }

    public function resetBookingForm(): void
    {
        $this->bookingConflictWarn = false;
        $this->resetValidation();
        $this->resetErrorBag();
        $this->reset(
            'bookingDate',
            'bookingTime',
            'bookingTimeHour',
            'bookingTimeMinute',
            'bookingTimePeriod',
            'bookingDuration',
            'bookingType',
            'bookingLocationType',
            'bookingNotes',
        );
        $this->populateBookingTimeFields('09:00');
        $this->bookingDuration = '45';
        $this->bookingType = AppointmentType::FollowUp->value;
        $this->bookingLocationType = AppointmentLocationType::Clinic->value;
    }

    public function setBookingTimePeriod(string $period): void
    {
        $this->bookingTimePeriod = strtoupper($period) === 'PM' ? 'PM' : 'AM';
        $this->syncBookingTimeFromFields();
    }

    public function updatedBookingTimeHour(): void
    {
        $this->syncBookingTimeFromFields();
    }

    public function updatedBookingTimeMinute(): void
    {
        $this->syncBookingTimeFromFields();
    }

    public function updatedBookingTimePeriod(): void
    {
        $this->syncBookingTimeFromFields();
    }

    public function updatedBookingTime(): void
    {
        $this->populateBookingTimeFields($this->bookingTime);
    }

    private function normalizeBookingTimeFields(): void
    {
        $hourRaw = preg_replace('/\D/', '', $this->bookingTimeHour) ?? '';
        $minuteRaw = preg_replace('/\D/', '', $this->bookingTimeMinute) ?? '';

        $hour = $hourRaw === '' ? 9 : (int) $hourRaw;
        $minute = $minuteRaw === '' ? 0 : (int) $minuteRaw;

        $this->bookingTimeHour = (string) max(1, min(12, $hour));
        $this->bookingTimeMinute = str_pad((string) max(0, min(59, $minute)), 2, '0', STR_PAD_LEFT);
    }

    private function syncBookingTimeFromFields(): void
    {
        $this->normalizeBookingTimeFields();
        $this->bookingTime = $this->composeBookingTime24();
    }

    private function populateBookingTimeFields(string $time24): void
    {
        $parts = explode(':', substr($time24, 0, 5));
        $hour = isset($parts[0]) ? (int) $parts[0] : 9;
        $minute = isset($parts[1]) ? (int) $parts[1] : 0;

        $period = $hour >= 12 ? 'PM' : 'AM';
        $hour12 = $hour % 12;

        if ($hour12 === 0) {
            $hour12 = 12;
        }

        $this->bookingTimeHour = (string) $hour12;
        $this->bookingTimeMinute = str_pad((string) $minute, 2, '0', STR_PAD_LEFT);
        $this->bookingTimePeriod = $period;
        $this->bookingTime = $this->composeBookingTime24();
    }

    private function composeBookingTime24(): string
    {
        $hour = max(1, min(12, (int) $this->bookingTimeHour));
        $minute = max(0, min(59, (int) $this->bookingTimeMinute));
        $period = strtoupper(trim($this->bookingTimePeriod));

        if ($period !== 'AM' && $period !== 'PM') {
            $period = 'AM';
        }

        $hour24 = $hour % 12;

        if ($period === 'PM') {
            $hour24 += 12;
        }

        return sprintf('%02d:%02d', $hour24, $minute);
    }

    public function saveBooking(): void
    {
        $this->syncBookingTimeFromFields();

        $this->validate([
            'bookingDate' => ['required', 'date', 'date_format:Y-m-d', 'after_or_equal:today'],
            'bookingTimeHour' => ['required', 'numeric', 'min:1', 'max:12'],
            'bookingTimeMinute' => ['required', 'numeric', 'min:0', 'max:59'],
            'bookingTimePeriod' => ['required', 'in:AM,PM'],
            'bookingTime' => ['required', 'date_format:H:i'],
            'bookingDuration' => [
                'required',
                'integer',
                'min:'.AppointmentFieldGuard::DURATION_MIN,
                'max:'.AppointmentFieldGuard::DURATION_MAX,
            ],
            'bookingType' => ['required', 'in:'.implode(',', AppointmentType::values())],
            'bookingLocationType' => ['required', 'in:'.implode(',', AppointmentLocationType::values())],
            'bookingNotes' => ['nullable', 'string', 'max:'.AppointmentFieldGuard::NOTES_MAX],
        ]);

        try {
            $data = new CreateAppointmentData(
                therapistId: (int) auth()->id(),
                patientId: $this->patientId,
                guestPatientName: null,
                date: $this->bookingDate,
                time: $this->bookingTime.':00',
                duration: (int) $this->bookingDuration,
                type: AppointmentType::from($this->bookingType),
                injuryId: null,
                notes: blank($this->bookingNotes) ? null : trim($this->bookingNotes),
                locationType: AppointmentLocationType::from($this->bookingLocationType),
            );

            app(CreateAppointmentAction::class)->execute($data);

            $this->resetBookingForm();
            $this->dispatch('close-booking-modal');
            $this->notifySuccess('Appointment booked successfully.');
        } catch (\Exception $e) {
            $this->notifyError('Could not book appointment: '.$e->getMessage());
        }
    }

    /**
     * @return array<string, string>
     */
    public function getBookingDurations(): array
    {
        return ['30' => '30 min', '45' => '45 min', '60' => '60 min', '90' => '90 min'];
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
        return $this->patient?->fullName() ?? 'Patient';
    }
}
