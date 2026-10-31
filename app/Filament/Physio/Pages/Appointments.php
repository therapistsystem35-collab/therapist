<?php

declare(strict_types=1);

namespace App\Filament\Physio\Pages;

use App\Core\Support\PhysioUiPrefs;
use App\Domains\Appointments\Actions\GetTherapistAppointmentStatsAction;
use App\Domains\Appointments\DTO\TherapistCalendarRangeQueryData;
use App\Domains\Appointments\DTO\UpdateAppointmentData;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentSource;
use App\Domains\Appointments\Interface\Services\IAppointmentClock;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Repositories\AppointmentRepository;
use App\Domains\Appointments\Services\AppointmentCalendarQueryService;
use App\Domains\Appointments\Services\AppointmentService;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Services\BookingCapacityProbeService;
use App\Domains\Booking\Services\BookingRequestSheetService;
use App\Domains\Patients\Repositories\PhysioPatientListRepository;
use App\Domains\Subscriptions\Services\FeatureAccessService;
use App\Filament\Concerns\NotifiesWithFilament;
use App\Filament\Physio\Concerns\ManagesAppointmentDetail;
use App\Filament\Physio\Concerns\RequiresActiveTherapistSubscription;
use App\Filament\Physio\Livewire\Concerns\ResolvesAppointmentBookingLocations;
use App\Filament\Physio\Support\AppointmentDetailPayload;
use BackedEnum;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Throwable;

class Appointments extends Page
{
    use ManagesAppointmentDetail;
    use NotifiesWithFilament;
    use RequiresActiveTherapistSubscription;
    use ResolvesAppointmentBookingLocations;

    /** Offset-less wall clock for FullCalendar's UTC coercion. */
    private const string CALENDAR_WALL_FORMAT = 'Y-m-d\\TH:i:s';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    protected string $view = 'filament.physio.pages.appointments';

    protected static ?string $navigationLabel = 'Appointments';

    protected static ?string $title = 'Appointments';

    protected static ?int $navigationSort = 20;

    protected static string|\UnitEnum|null $navigationGroup = 'Clinical';

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return null;
    }

    // ─── Repository — injected for read queries only ──────────────────────────

    protected AppointmentRepository $repository;

    protected FeatureAccessService $featureAccessService;

    protected IAppointmentClock $clock;

    public function boot(
        AppointmentRepository $repository,
        FeatureAccessService $featureAccessService,
        IAppointmentClock $clock,
    ): void {
        $this->repository = $repository;
        $this->featureAccessService = $featureAccessService;
        $this->clock = $clock;
    }

    // ─── View state (Alpine controls these — Livewire holds for SSR) ───────────
    public string $calendarView = 'day'; // month | week | day

    // ─── Navigation state ────────────────────────────────────────────────────
    public int $currentYear = 2026;

    public int $currentMonth = 5;

    public int $currentDay = 26;

    /**
     * Pin the calendar to today on first render; restore the last chosen view.
     */
    public function mount(): void
    {
        $today = Carbon::now();
        $this->currentYear = (int) $today->year;
        $this->currentMonth = (int) $today->month;
        $this->currentDay = (int) $today->day;
        $storedCalendarView = (string) request()->cookie(PhysioUiPrefs::COOKIE_CALENDAR_VIEW, '');
        if ($storedCalendarView === '' && self::requestPrefersMobileWeekCalendar()) {
            $this->calendarView = 'week';
        } else {
            $this->calendarView = PhysioUiPrefs::calendarView('day');
        }

        $this->applyDeepLink();
    }

    /**
     * Deep links from the booking emails (BookingTherapistNotifier). `?date=Y-m-d` opens the calendar on
     * that day in the day view (a confirmed or cancelled online booking); `?booking_requests=1` opens the
     * pending requests sheet over the page through its existing `open-booking-requests` event. Anything
     * else in the query is ignored, and a bad date leaves the calendar on today.
     */
    private function applyDeepLink(): void
    {
        $date = request()->query('date');

        if (is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1) {
            $day = Carbon::createFromFormat('!Y-m-d', $date);

            if ($day !== false && $day->format('Y-m-d') === $date) {
                $this->currentYear = (int) $day->year;
                $this->currentMonth = (int) $day->month;
                $this->currentDay = (int) $day->day;
                $this->calendarView = 'day';
            }
        }

        if ((bool) config('booking.enabled') && request()->query('booking_requests') === '1') {
            $this->dispatch('open-booking-requests');
        }
    }

    private static function requestPrefersMobileWeekCalendar(): bool
    {
        $userAgent = (string) request()->userAgent();

        return preg_match('/Android|webOS|iPhone|iPad|iPod|IEMobile|Opera Mini/i', $userAgent) === 1;
    }

    // ─── Search / filter ──────────────────────────────────────────────────────
    public string $statusFilter = 'all';

    public function updatedStatusFilter(): void
    {
        $this->dispatch('appointments-updated');
    }

    public string $locationFilter = 'all';

    public function updatedLocationFilter(): void
    {
        $this->dispatch('appointments-updated');
    }

    /** "all" or "online": only appointments booked through the booking link (spec 10.11), plus waiting requests. */
    public string $sourceFilter = 'all';

    public function updatedSourceFilter(): void
    {
        if ($this->sourceFilter !== self::SOURCE_FILTER_ONLINE) {
            $this->sourceFilter = 'all';
        }

        $this->dispatch('appointments-updated');
    }

    public const string SOURCE_FILTER_ONLINE = 'online';

    // Toolbar patient filter — separate from the slide-over patient search.
    public string $toolbarPatientSearch = '';

    public int $toolbarSelectedPatientId = 0;

    public string $toolbarSelectedGuestName = '';

    public array $toolbarPatientResults = [];

    // ─── Therapist id helper ─────────────────────────────────────────────────

    protected function therapistId(): int
    {
        return (int) auth()->id();
    }

    // ─── Stat card helpers — cached for 30s per therapist ─────────────────────

    public function getTodayCount(): int
    {
        return app(GetTherapistAppointmentStatsAction::class)->todayCount($this->therapistId());
    }

    public function getRemainingWeekCount(): int
    {
        return app(GetTherapistAppointmentStatsAction::class)->remainingWeekCount($this->therapistId());
    }

    public function getMissedWeekCount(): int
    {
        return app(GetTherapistAppointmentStatsAction::class)->missedWeekCount($this->therapistId());
    }

    // ─── Toolbar patient filter ──────────────────────────────────────────────

    public function updatedToolbarPatientSearch(): void
    {
        $hadSelection = $this->toolbarSelectedPatientId > 0
            || $this->toolbarSelectedGuestName !== '';
        $this->toolbarSelectedPatientId = 0;
        $this->toolbarSelectedGuestName = '';

        if ($hadSelection) {
            $this->dispatch('appointments-updated');
        }

        if (blank($this->toolbarPatientSearch) || strlen($this->toolbarPatientSearch) < 2) {
            $this->toolbarPatientResults = [];

            return;
        }

        $term = trim($this->toolbarPatientSearch);

        $results = app(PhysioPatientListRepository::class)
            ->searchForTherapist(
                therapistUserId: $this->therapistId(),
                term: $term,
                limit: 8,
            );

        $patientHits = $results
            ->map(function ($p): array {
                $rawPhone = $p->user?->phone !== null && $p->user->phone !== ''
                    ? (string) $p->user->phone
                    : null;

                return [
                    'key' => 'patient-'.(int) $p->id,
                    'kind' => 'patient',
                    'id' => (int) $p->id,
                    'is_guest' => false,
                    'name' => $this->bookingPatientUserDisplayName($p->user),
                    'phone' => $rawPhone,
                ];
            })
            ->values()
            ->all();

        $guestHits = array_map(
            fn (string $name): array => [
                'key' => 'guest-'.$name,
                'kind' => 'guest',
                'id' => 0,
                'is_guest' => true,
                'name' => $name,
                'phone' => null,
            ],
            $this->repository->searchGuestNames($this->therapistId(), $term, 5),
        );

        $this->toolbarPatientResults = array_merge($patientHits, $guestHits);
    }

    public function selectToolbarPatient(int $patientId, string $patientName): void
    {
        $this->toolbarSelectedPatientId = $patientId;
        $this->toolbarSelectedGuestName = '';
        $this->toolbarPatientSearch = $patientName;
        $this->toolbarPatientResults = [];
        $this->dispatch('appointments-updated');
    }

    public function selectToolbarGuest(string $guestName): void
    {
        $this->toolbarSelectedPatientId = 0;
        $this->toolbarSelectedGuestName = $guestName;
        $this->toolbarPatientSearch = $guestName;
        $this->toolbarPatientResults = [];
        $this->dispatch('appointments-updated');
    }

    public function clearToolbarPatient(): void
    {
        $this->toolbarSelectedPatientId = 0;
        $this->toolbarSelectedGuestName = '';
        $this->toolbarPatientSearch = '';
        $this->toolbarPatientResults = [];
        $this->dispatch('appointments-updated');
    }

    public function toolbarGuestNameFilter(): ?string
    {
        return $this->toolbarSelectedGuestName !== ''
            ? $this->toolbarSelectedGuestName
            : null;
    }

    // ─── FullCalendar Event Feed ─────────────────────────────────────────────

    public function getCalendarEvents(string $rangeStart, string $rangeEnd): array
    {
        $start = Carbon::parse($rangeStart)->format('Y-m-d');
        $endInclusive = Carbon::parse($rangeEnd)->subSecond()->format('Y-m-d');

        if (Carbon::parse($start)->gt(Carbon::parse($endInclusive))) {
            return [];
        }

        $practiceTimezone = $this->currentPracticeTimezone();

        $appointments = app(AppointmentCalendarQueryService::class)
            ->forRange(new TherapistCalendarRangeQueryData(
                therapistId: $this->therapistId(),
                start: $start,
                end: $endInclusive,
                status: $this->statusFilter !== 'all' ? $this->statusFilter : null,
                patientId: $this->toolbarSelectedPatientId > 0
                    ? $this->toolbarSelectedPatientId : null,
                locationType: $this->locationFilter !== 'all' ? $this->locationFilter : null,
                guestName: $this->toolbarGuestNameFilter(),
                source: $this->sourceFilter === self::SOURCE_FILTER_ONLINE ? AppointmentSource::OnlineBooking->value : null,
            ))
            ->map(fn (AppointmentSchedule $appt): array => $this->mapAppointmentToCalendarEvent($appt, $practiceTimezone))
            ->values()
            ->all();

        return [...$appointments, ...$this->pendingPlaceholderEvents($start, $endInclusive)];
    }

    /**
     * Pending booking requests as faded, non draggable placeholders on their slot (spec 10.9), in the
     * month, week and day views alike. They are not appointments: no detail, no appointment id, never
     * editable. Hidden while a status, location type or patient filter is on, because none of those
     * describe a request. The "Online booked" source filter keeps them: every request came through the
     * booking link, so it is the online booking that is still waiting.
     *
     * The feed is read again whenever the waiting requests change (BookingRequestsSheet poll, and as soon
     * as the browser tab is shown again), so a request sent while the calendar is open appears on its own.
     *
     * @return list<array<string, mixed>>
     */
    private function pendingPlaceholderEvents(string $start, string $endInclusive): array
    {
        if (! (bool) config('booking.enabled')
            || $this->statusFilter !== 'all'
            || $this->locationFilter !== 'all'
            || $this->toolbarSelectedPatientId > 0
            || $this->toolbarGuestNameFilter() !== null) {
            return [];
        }

        return app(BookingRequestSheetService::class)
            ->pendingRequests($this->therapistId())
            ->filter(fn (BookingRequest $request): bool => $request->date->toDateString() >= $start && $request->date->toDateString() <= $endInclusive)
            ->map(function (BookingRequest $request): array {
                $startWall = CarbonImmutable::parse($request->date->toDateString().' '.substr((string) $request->start_time, 0, 5), 'UTC');
                $endAt = $startWall->addMinutes(max(1, (int) $request->duration_min));
                $displayEnd = $endAt->gt($startWall->endOfDay()) ? $startWall->endOfDay() : $endAt;
                $name = $request->patient !== null
                    ? trim((string) $request->patient->user?->fullName())
                    : trim((string) $request->full_name);

                return [
                    'title' => __('booking.physio_calendar.request_title', ['name' => $name !== '' ? $name : __('booking.physio_calendar.request_patient')]),
                    'start' => $startWall->format(self::CALENDAR_WALL_FORMAT),
                    'end' => $displayEnd->format(self::CALENDAR_WALL_FORMAT),
                    'editable' => false,
                    'startEditable' => false,
                    'durationEditable' => false,
                    'classNames' => ['appt-fc-event', 'appt-fc-event--pending'],
                    'extendedProps' => [
                        'status' => 'pending',
                        'pending_request' => true,
                        'request_id' => (int) $request->id,
                        'duration_minutes' => (int) $request->duration_min,
                    ],
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function currentPracticeTimezone(): string
    {
        return $this->clock->practiceZone($this->therapistId());
    }

    /**
     * Full patient display name including optional middle name.
     *
     * @param  object{first_name?:string|null,middle_name?:string|null,last_name?:string|null}|null  $user
     */
    private function bookingPatientUserDisplayName(?object $user): string
    {
        if ($user === null) {
            return '';
        }

        return trim(collect([
            $user->first_name ?? null,
            $user->middle_name ?? null,
            $user->last_name ?? null,
        ])->filter(fn (mixed $part): bool => filled($part))->implode(' '));
    }

    private function bookingAppointmentPatientDisplayName(AppointmentSchedule $appt): string
    {
        if (filled($appt->guest_patient_name)) {
            return trim((string) $appt->guest_patient_name);
        }

        return $this->bookingPatientUserDisplayName($appt->patient?->user);
    }

    /**
     * FullCalendar runs with timeZone 'UTC' as a wall-clock coercion, so
     * events are offset-less stored wall clocks, read from the same instant
     * as the detail label and abbreviation.
     */
    private function mapAppointmentToCalendarEvent(AppointmentSchedule $appt, string $practiceTimezone): array
    {
        $startWall = self::calendarWallClock($this->clock->displayStartAt($appt));
        $durationMinutes = max(1, (int) $appt->duration);
        $endAt = $startWall->addMinutes($durationMinutes);
        $dayEnd = $startWall->endOfDay();
        $displayEnd = $endAt->gt($dayEnd) ? $dayEnd : $endAt;
        $displayName = $this->bookingAppointmentPatientDisplayName($appt);
        $online = $appt->source === AppointmentSource::OnlineBooking;

        // Prefer classNames over FullCalendar `color` — `color` forces white text
        // on pastel fills and breaks contrast. Theme fills/text live in CSS.
        $classNames = array_values(array_filter([
            'appt-fc-event',
            'appt-fc-event--'.$appt->displayStatusValue(),
            'appt-fc-event-type--'.$appt->type->value,
            'appt-loc-fc-event--'.$appt->location_type->value,
            $endAt->gt($dayEnd) ? 'appt-fc-event--continues-next-day' : null,
            // The badge, the teal edge and the globe follow provenance, not status, and stay for the life of
            // the appointment (spec 10.10). The globe takes the place of the clinic icon: online is clinic only.
            $online ? 'appt-fc-event--online' : null,
            $online ? 'appt-fc-icon--globe' : null,
        ]));

        return [
            'title' => $displayName !== '' ? $displayName : '—',
            'start' => $startWall->format(self::CALENDAR_WALL_FORMAT),
            'end' => $displayEnd->format(self::CALENDAR_WALL_FORMAT),
            'editable' => true,
            'startEditable' => true,
            'durationEditable' => true,
            'classNames' => $classNames,
            'extendedProps' => [
                'status' => $appt->status->value,
                'type' => $appt->type->value,
                'location_type' => $appt->location_type->value,
                'appointment_id' => (int) $appt->id,
                'is_guest' => $appt->patient_id === null,
                'online_booked' => $online,
                'injury_id' => $appt->injury_id !== null ? (int) $appt->injury_id : null,
                'duration_minutes' => $durationMinutes,
                'continues_next_day' => $endAt->gt($dayEnd),
                'detail' => AppointmentDetailPayload::fromModel(
                    $appt,
                    $displayName,
                    currentPracticeTimezone: $practiceTimezone,
                ),
            ],
        ];
    }

    /**
     * The words the calendar script draws itself (badge, agenda rows), in the panel language.
     *
     * @return array<string, string>
     */
    public function getCalendarLabels(): array
    {
        return [
            'onlineBooked' => __('booking.physio_calendar.online_badge'),
            'requestStatus' => __('booking.physio_calendar.request_status'),
            'requestOpen' => __('booking.physio_calendar.request_open'),
        ];
    }

    /**
     * Practice-zone "now" for the grid's now-indicator, as an offset-less wall clock.
     */
    public function getCalendarNow(): string
    {
        return $this->clock->nowFor($this->therapistId())->format(self::CALENDAR_WALL_FORMAT);
    }

    private static function calendarWallClock(CarbonImmutable $zoned): CarbonImmutable
    {
        return CarbonImmutable::parse($zoned->format('Y-m-d H:i:s'), 'UTC');
    }

    /**
     * FullCalendar duration string (H:MM) — hours and minutes, never MM > 59.
     */
    private function formatCalendarDuration(int $minutes): string
    {
        $hours = intdiv($minutes, 60);
        $mins = $minutes % 60;

        return sprintf('%02d:%02d', $hours, $mins);
    }

    public function getFullCalendarViewName(): string
    {
        return match ($this->calendarView) {
            'month' => 'dayGridMonth',
            'week' => 'timeGridWeek',
            default => 'timeGridDay',
        };
    }

    public function getCalendarAnchorDate(): string
    {
        return $this->calendarAnchorCarbon()->format('Y-m-d');
    }

    private function clampCurrentDay(): void
    {
        $daysInMonth = (int) Carbon::create($this->currentYear, $this->currentMonth, 1)->daysInMonth;
        if ($this->currentDay > $daysInMonth) {
            $this->currentDay = $daysInMonth;
        }
        if ($this->currentDay < 1) {
            $this->currentDay = 1;
        }
    }

    private function calendarAnchorCarbon(): Carbon
    {
        $daysInMonth = (int) Carbon::create($this->currentYear, $this->currentMonth, 1)->daysInMonth;
        $day = min(max(1, $this->currentDay), $daysInMonth);

        return Carbon::create($this->currentYear, $this->currentMonth, $day)->startOfDay();
    }

    public function changeCalendarView(string $view): void
    {
        if (! in_array($view, ['month', 'week', 'day'], true)) {
            return;
        }

        $this->calendarView = $view;
        PhysioUiPrefs::rememberCalendarView($view);
        $this->clampCurrentDay();
        $this->skipRender();
    }

    private function dispatchCalendarSync(): void
    {
        $this->dispatch(
            'appointments-calendar-sync',
            view: $this->getFullCalendarViewName(),
            date: $this->getCalendarAnchorDate(),
        );
    }

    // ─── Drag and Resize Handlers ────────────────────────────────────────────

    /** What a drag or resize answers while the capacity warning waits for "Save anyway". */
    public const string CALENDAR_MOVE_NEEDS_CONFIRM = 'confirm';

    /**
     * The drag or resize waiting on the capacity warning, saved as it is by "Save anyway".
     *
     * @var array{id: int, date: string, time: string, duration: ?int}|null
     */
    #[Locked]
    public ?array $calendarMove = null;

    /** @var array{capacity: int, appointments: int, holds: int, peak: int}|null BookingCapacityProbeService::probe() */
    public ?array $calendarCapacityWarning = null;

    public function rescheduleFromCalendar(int $id, string $newDate, string $newTime): bool|string
    {
        return $this->moveFromCalendar($id, $newDate, $newTime, null, false);
    }

    public function resizeFromCalendar(int $id, string $newDate, string $newTime, int $newDuration): bool|string
    {
        return $this->moveFromCalendar($id, $newDate, $newTime, $newDuration, false);
    }

    /**
     * "Save anyway" after the capacity warning: the move the warning was about, never a hard block.
     */
    public function saveCalendarMoveAnyway(): bool
    {
        $move = $this->calendarMove;
        $this->calendarMove = null;
        $this->calendarCapacityWarning = null;

        if ($move === null) {
            return false;
        }

        $saved = $this->moveFromCalendar($move['id'], $move['date'], $move['time'], $move['duration'], true);

        if ($saved !== true) {
            // The calendar still shows the dropped place: read the stored times again.
            $this->invalidateCache(refreshCalendar: true);
        }

        return $saved === true;
    }

    /**
     * "Change the time": nothing was saved, so the calendar reads the stored times and the event goes back.
     */
    public function dismissCalendarCapacityWarning(): void
    {
        $this->calendarMove = null;
        $this->calendarCapacityWarning = null;
        $this->dispatch('appointments-updated');
    }

    /**
     * true when saved, false on an error (the calendar puts the event back), or
     * CALENDAR_MOVE_NEEDS_CONFIRM when the new time would pass the location's online booking capacity
     * (spec 10.13): the same probe and "Save anyway" step as the booking modal, before anything is saved.
     */
    private function moveFromCalendar(int $id, string $newDate, string $newTime, ?int $newDuration, bool $saveAnyway): bool|string
    {
        try {
            if (! $this->persistCalendarReschedule($id, $newDate, $newTime, $newDuration, $saveAnyway)) {
                return self::CALENDAR_MOVE_NEEDS_CONFIRM;
            }

            $this->notifySuccess($newDuration === null ? 'Appointment rescheduled.' : 'Appointment updated.');

            return true;
        } catch (Throwable $e) {
            report($e);
            $this->notifyError($e->getMessage());

            return false;
        }
    }

    /**
     * Saves the move, or stops before saving for the capacity warning and returns false.
     */
    private function persistCalendarReschedule(
        int $id,
        string $newDate,
        string $newTime,
        ?int $newDuration,
        bool $saveAnyway,
    ): bool {
        $appt = $this->repository->findForTherapist($id, $this->therapistId());

        if ($appt === null) {
            throw new \RuntimeException('Appointment not found.');
        }

        $this->authorize('update', $appt);

        $parsedDate = Carbon::createFromFormat('Y-m-d', $newDate);
        if ($parsedDate === false) {
            throw new \RuntimeException('Invalid appointment date.');
        }

        $timeNormalized = strlen($newTime) === 5 ? $newTime.':00' : $newTime;

        if (! preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $timeNormalized)) {
            throw new \RuntimeException('Invalid appointment time.');
        }

        $duration = $newDuration ?? (int) $appt->duration;

        if (! $saveAnyway && $appt->location_type === AppointmentLocationType::Clinic) {
            $warning = app(BookingCapacityProbeService::class)->probe(
                $this->therapistId(),
                $appt->therapist_location_id !== null ? (int) $appt->therapist_location_id : null,
                $newDate,
                $timeNormalized,
                $duration,
                (int) $appt->id,
            );

            if ($warning !== null) {
                $this->calendarMove = ['id' => (int) $appt->id, 'date' => $newDate, 'time' => $newTime, 'duration' => $newDuration];
                $this->calendarCapacityWarning = $warning;
                $this->dispatch('appointments-capacity-warning');

                return false;
            }
        }

        $data = new UpdateAppointmentData(
            appointmentId: $id,
            date: $newDate,
            time: $timeNormalized,
            duration: $duration,
            type: $appt->type,
            injuryId: $appt->injury_id !== null ? (int) $appt->injury_id : null,
            notes: $appt->notes,
            locationType: $appt->location_type,
            therapistLocationId: $appt->therapist_location_id !== null
                ? (int) $appt->therapist_location_id
                : null,
        );

        app(AppointmentService::class)->update($data, $this->therapistId());

        $this->invalidateCache(refreshCalendar: true);

        return true;
    }

    // ─── Detail-panel actions (see ManagesAppointmentDetail) ─────────────────

    protected function afterAppointmentDetailMutation(): void
    {
        $this->invalidateCache();
    }

    // ─── Cache invalidation ──────────────────────────────────────────────────

    public function invalidateCache(bool $refreshCalendar = true): void
    {
        GetTherapistAppointmentStatsAction::forgetCache($this->therapistId());

        if ($refreshCalendar) {
            $this->dispatch('appointments-updated');
        }
    }

    #[On('appointment-saved')]
    public function handleAppointmentSaved(): void
    {
        $this->invalidateCache();
    }

    // ─── Navigation ──────────────────────────────────────────────────────────

    public function navigatePrev(): void
    {
        if ($this->calendarView === 'month') {
            $this->currentMonth--;
            if ($this->currentMonth < 1) {
                $this->currentMonth = 12;
                $this->currentYear--;
            }
            $this->clampCurrentDay();
        } elseif ($this->calendarView === 'week') {
            $date = $this->calendarAnchorCarbon()->subWeek();
            $this->currentYear = (int) $date->year;
            $this->currentMonth = (int) $date->month;
            $this->currentDay = (int) $date->day;
        } else {
            $date = $this->calendarAnchorCarbon()->subDay();
            $this->currentYear = (int) $date->year;
            $this->currentMonth = (int) $date->month;
            $this->currentDay = (int) $date->day;
        }

        $this->dispatchCalendarSync();
    }

    public function navigateNext(): void
    {
        if ($this->calendarView === 'month') {
            $this->currentMonth++;
            if ($this->currentMonth > 12) {
                $this->currentMonth = 1;
                $this->currentYear++;
            }
            $this->clampCurrentDay();
        } elseif ($this->calendarView === 'week') {
            $date = $this->calendarAnchorCarbon()->addWeek();
            $this->currentYear = (int) $date->year;
            $this->currentMonth = (int) $date->month;
            $this->currentDay = (int) $date->day;
        } else {
            $date = $this->calendarAnchorCarbon()->addDay();
            $this->currentYear = (int) $date->year;
            $this->currentMonth = (int) $date->month;
            $this->currentDay = (int) $date->day;
        }

        $this->dispatchCalendarSync();
    }

    public function goToday(): void
    {
        $today = Carbon::now();
        $this->currentYear = (int) $today->year;
        $this->currentMonth = (int) $today->month;
        $this->currentDay = (int) $today->day;
        $this->calendarView = 'day';
        PhysioUiPrefs::rememberCalendarView('day');

        $this->dispatchCalendarSync();
    }

    public function switchToDay(int $year, int $month, int $day): void
    {
        $this->currentYear = $year;
        $this->currentMonth = $month;
        $this->currentDay = $day;
        $this->calendarView = 'day';
        PhysioUiPrefs::rememberCalendarView('day');

        $this->dispatchCalendarSync();
    }

    // ─── Blade helpers ───────────────────────────────────────────────────────

    public function getMonthName(): string
    {
        return Carbon::create($this->currentYear, $this->currentMonth, 1)->format('F');
    }

    public function getCalendarTitle(): string
    {
        if ($this->calendarView === 'month') {
            return $this->getMonthName().' '.$this->currentYear;
        }

        if ($this->calendarView === 'week') {
            $date = $this->calendarAnchorCarbon();
            $sunday = $date->copy()->startOfWeek(Carbon::SUNDAY);
            $saturday = $sunday->copy()->addDays(6);

            return $sunday->format('M d').' – '.$saturday->format('M d, Y');
        }

        return $this->calendarAnchorCarbon()->format('D, M d Y');
    }
}
