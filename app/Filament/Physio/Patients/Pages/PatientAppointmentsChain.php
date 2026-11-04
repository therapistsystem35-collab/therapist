<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Pages;

use App\Core\Support\Traits\AuthorizesPhysioPatientAccess;
use App\Core\Support\Traits\DecryptsRouteIds;
use App\Domains\Appointments\Actions\GetPatientAppointmentChainStatsAction;
use App\Domains\Appointments\DTO\AppointmentChainStatsData;
use App\Domains\Appointments\Interface\Services\IAppointmentClock;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Repositories\AppointmentRepository;
use App\Domains\Appointments\Support\AppointmentUpcomingRule;
use App\Domains\Appointments\Support\TherapistTimezone;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\PatientService;
use App\Filament\Concerns\NotifiesWithFilament;
use App\Filament\Physio\Concerns\BuildsPhysioPatientBreadcrumbs;
use App\Filament\Physio\Concerns\ManagesAppointmentDetail;
use App\Filament\Physio\Patients\Concerns\ManagesPatientAppointmentBooking;
use App\Filament\Physio\Support\AppointmentDetailPayload;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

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

    /** Chain date filter (Y-m-d), shared with Alpine. Narrows the list and the status counts. */
    #[Url(as: 'date', except: null)]
    public ?string $filterDate = null;

    /** Chain status filter: one of CHAIN_STATUSES. Narrows the list only, never the counts. */
    #[Url(as: 'status', except: null)]
    public ?string $filterStatus = null;

    /**
     * Header counts in display order => the existing status pill each one takes when active
     * (Upcoming is a subset of Scheduled, so it wears the Scheduled blue).
     */
    public const array CHAIN_STATUSES = [
        'completed' => 'completed',
        'cancelled' => 'cancelled',
        'missed' => 'missed',
        'upcoming' => 'scheduled',
    ];

    /** Practice-zone wall clock for this request; rows and counts read the same instant. */
    private ?string $localNow = null;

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

        $patient = app(PatientService::class)->findForTherapist($this->patientId, (int) auth()->id());
        if ($patient === null) {
            abort(404);
        }

        $this->authorize('view', $patient);
        $this->patient = $patient;
        $this->normalizeFilters();
    }

    /** The URL (or a crafted request) can carry anything: unknown values drop the filter. */
    public function updated(string $property): void
    {
        if (in_array($property, ['filterDate', 'filterStatus'], true)) {
            $this->normalizeFilters();
        }
    }

    public function localNow(): string
    {
        return $this->localNow ??= AppointmentUpcomingRule::localNow(app(IAppointmentClock::class), (int) auth()->id());
    }

    public function isUpcoming(AppointmentSchedule $appointment): bool
    {
        return AppointmentUpcomingRule::matches($appointment, $this->localNow());
    }

    public function getChainStatsProperty(): AppointmentChainStatsData
    {
        return app(GetPatientAppointmentChainStatsAction::class)->execute(
            (int) auth()->id(),
            (int) $this->patient->id,
            $this->filterDate,
            $this->localNow(),
        );
    }

    /**
     * The non-zero counts for the header, in display order.
     *
     * @return list<array{status: string, count: int, label: string, pill: string}>
     */
    public function chainStatParts(AppointmentChainStatsData $stats): array
    {
        $parts = [];

        foreach (self::CHAIN_STATUSES as $status => $pill) {
            $count = $stats->{$status};
            if ($count > 0) {
                $parts[] = ['status' => $status, 'count' => $count, 'label' => $count.' '.$status, 'pill' => $pill];
            }
        }

        return $parts;
    }

    /** Rows the active filters show: the server count of the filtered status (or all) for the filtered day. */
    public function visibleChainCount(AppointmentChainStatsData $stats): int
    {
        return $this->filterStatus !== null ? $stats->{$this->filterStatus} : $stats->total;
    }

    private function normalizeFilters(): void
    {
        $date = $this->filterDate;
        $parsed = $date !== null ? \DateTimeImmutable::createFromFormat('!Y-m-d', $date) : false;
        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            $this->filterDate = null;
        }

        if (! array_key_exists((string) $this->filterStatus, self::CHAIN_STATUSES)) {
            $this->filterStatus = null;
        }
    }

    /**
     * @return Collection<int, AppointmentSchedule>
     */
    public function getAppointmentsProperty(): Collection
    {
        return app(AppointmentRepository::class)->listForPatient(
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
        $patientName = $this->patient?->fullName() ?? '';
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
