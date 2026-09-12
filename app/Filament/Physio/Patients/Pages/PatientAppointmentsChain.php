<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Pages;

use App\Core\Support\Traits\AuthorizesPhysioPatientAccess;
use App\Core\Support\Traits\DecryptsRouteIds;
use App\Domains\Appointments\Interface\Repositories\IAppointmentRepository;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Support\TherapistTimezone;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Presenters\PatientPresenter;
use App\Filament\Concerns\NotifiesWithFilament;
use App\Filament\Physio\Concerns\BuildsPhysioPatientBreadcrumbs;
use App\Filament\Physio\Concerns\ManagesAppointmentDetail;
use App\Filament\Physio\Patients\Concerns\ManagesPatientAppointmentBooking;
use App\Filament\Physio\Support\AppointmentDetailPayload;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;

class PatientAppointmentsChain extends Page
{
    use AuthorizesPhysioPatientAccess;
    use BuildsPhysioPatientBreadcrumbs;
    use DecryptsRouteIds;
    use ManagesAppointmentDetail;
    use ManagesPatientAppointmentBooking;
    use NotifiesWithFilament;

    public string $encryptedPatientId = '';

    #[Locked]
    public int $patientId = 0;

    public Patient $patient;

    protected static ?string $slug = 'patients/appointments';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = '';

    protected ?string $heading = '';

    protected ?string $subheading = '';

    protected string $view = 'filament.physio.patients.folders.appointments-chain';

    public static function canAccess(): bool
    {
        return auth()->user()?->isPhysioTherapist() ?? false;
    }

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $this->patientId = $this->decryptPatientId();
        $this->encryptedPatientId = $this->encryptedPatientIdFromRequest($this->patientId);
        $this->authorizePatientOwnership($this->patientId);

        $patient = app(IPatientService::class)->findForTherapist($this->patientId, (int) auth()->id());
        if ($patient === null) {
            abort(404);
        }

        $this->authorize('view', $patient);
        $this->patient = $patient;
    }

    /**
     * @return Collection<int, AppointmentSchedule>
     */
    public function getAppointmentsProperty(): Collection
    {
        return app(IAppointmentRepository::class)->listForPatient(
            (int) auth()->id(),
            (int) $this->patient->id,
        );
    }

    /**
     * Detail overlay payloads keyed by appointment id, so the chain can open
     * the overlay client-side without a Livewire round-trip.
     *
     * @param  Collection<int, AppointmentSchedule>  $appointments
     * @return array<int, array<string, mixed>>
     */
    public function appointmentDetailPayloads(Collection $appointments): array
    {
        $patientName = PatientPresenter::fullName($this->patient);
        $patientPhone = $this->patient->user?->phone;

        $practiceTimezone = auth()->user()?->therapistProfile !== null
            ? TherapistTimezone::current(auth()->user()->therapistProfile)
            : TherapistTimezone::DEFAULT;

        return $appointments
            ->mapWithKeys(fn (AppointmentSchedule $appointment): array => [
                (int) $appointment->id => AppointmentDetailPayload::fromModel(
                    $appointment,
                    $patientName,
                    $patientPhone,
                    currentPracticeTimezone: $practiceTimezone,
                ),
            ])
            ->all();
    }

    /**
     * @return list<array{label: string, url: string|null}>
     */
    public function getPageBreadcrumbItems(): array
    {
        return $this->patientSectionPageBreadcrumbItems(
            $this->patient,
            $this->encryptedPatientId,
            'Appointments',
        );
    }

    public function getTitle(): string
    {
        return '';
    }
}
