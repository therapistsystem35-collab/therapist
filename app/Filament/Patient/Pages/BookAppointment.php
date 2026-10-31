<?php

declare(strict_types=1);

namespace App\Filament\Patient\Pages;

use App\Domains\Appointments\Interface\Services\IAppointmentClock;
use App\Domains\Booking\Actions\CancelAppointmentByPatientAction;
use App\Domains\Booking\Actions\CancelBookingRequestByPatientAction;
use App\Domains\Booking\Actions\CreateBookingRequestAction;
use App\Domains\Booking\DTO\CreateBookingRequestData;
use App\Domains\Booking\DTO\CreateBookingRequestResult as R;
use App\Domains\Booking\DTO\ManageCancelResult;
use App\Domains\Booking\DTO\SlotQueryData;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Interface\Services\IAvailabilityService;
use App\Domains\Booking\Services\BookingPortalService;
use App\Domains\Booking\Support\BookingPatientDate;
use App\Domains\Booking\Support\BookingRateLimits;
use App\Domains\Users\Models\User;
use App\Support\Localization\PublicLocale;
use BackedEnum;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Str;

/**
 * "Book appointment" in the patient portal (spec 8). The patient is signed in, so there is no phone
 * verification and no identity step: they pick the therapist (when there is more than one), the patient
 * (themselves or a dependent), a location and a time. A verified returning patient is confirmed right
 * away when the slot has room. The same engine, limits, strikes and capacity lock as the public link,
 * through CreateBookingRequestAction::executeForPortal().
 *
 * Their own and their dependents' appointments, and the requests sent from their phone, are listed below,
 * with cancel where allowed. Every word on the page is in the booking_portal lang file.
 */
class BookAppointment extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    protected static ?string $slug = 'book-appointment';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.patient.pages.book-appointment';

    public ?int $therapistId = null;

    public ?int $patientId = null;

    public ?int $locationId = null;

    public ?string $date = null;

    public bool $consent = false;

    /** The slot the patient chose and is about to confirm, "H:i". */
    public ?string $time = null;

    public string $idempotencyKey = '';

    /** @var array{status: string, message: string}|null */
    public ?array $outcome = null;

    /** @var list<array{start: string, date: string}> */
    public array $nextSlots = [];

    public function mount(): void
    {
        abort_unless((bool) config('booking.enabled'), 404);
        abort_unless(auth()->user()?->isPatient(), 403);

        $options = $this->options();

        if ($options !== []) {
            $this->therapistId = $options[0]['therapist']->id;
            $this->afterTherapistChanged();
        }
    }

    public function getTitle(): string
    {
        return __('booking_portal.title');
    }

    public function getBreadcrumbs(): array
    {
        return [Reports::getUrl(panel: 'patient') => __('booking_portal.breadcrumb_home'), null => __('booking_portal.title')];
    }

    // ─── Choices ─────────────────────────────────────────────────────────────

    public function updatedTherapistId(): void
    {
        $this->afterTherapistChanged();
    }

    public function updatedLocationId(): void
    {
        $this->date = null;
        $this->time = null;
        $this->outcome = null;
    }

    public function updatedDate(): void
    {
        $this->time = null;
        $this->outcome = null;
    }

    private function afterTherapistChanged(): void
    {
        $option = $this->selectedOption();

        $this->patientId = $option['patients'][0]['id'] ?? null;
        $this->locationId = isset($option['locations'][0]) ? (int) $option['locations'][0]->id : null;
        $this->date = null;
        $this->time = null;
        $this->outcome = null;
    }

    public function chooseTime(string $time): void
    {
        $this->time = $time;
        $this->idempotencyKey = (string) Str::uuid();
        $this->outcome = null;
    }

    // ─── Book ────────────────────────────────────────────────────────────────

    public function book(): void
    {
        $viewer = auth()->user();

        if (! $viewer instanceof User || $this->therapistId === null || $this->locationId === null || $this->date === null || $this->time === null) {
            return;
        }

        $result = app(CreateBookingRequestAction::class)->executeForPortal(new CreateBookingRequestData(
            therapistId: $this->therapistId,
            therapistLocationId: $this->locationId,
            date: $this->date,
            startTime: $this->time,
            patientType: BookingPatientType::Returning,
            patientId: $this->patientId,
            fullName: null,
            consent: $this->consent,
            idempotencyKey: $this->idempotencyKey !== '' ? $this->idempotencyKey : (string) Str::uuid(),
            turnstileToken: '',
            honeypot: null,
            ip: request()->ip(),
            locale: PublicLocale::normalize(app()->getLocale()),
        ), $viewer);

        $this->nextSlots = [];

        $this->outcome = match ($result->status) {
            R::CONFIRMED => ['status' => 'ok', 'message' => __('booking_portal.outcome.confirmed')],
            R::PENDING => ['status' => 'ok', 'message' => __('booking_portal.outcome.pending')],
            R::REPLAYED => ['status' => 'ok', 'message' => __('booking_portal.outcome.replayed')],
            R::SLOT_UNAVAILABLE => ['status' => 'warn', 'message' => __('booking_portal.outcome.slot_unavailable')],
            R::BLOCKED => ['status' => 'error', 'message' => __('booking_portal.outcome.blocked')],
            R::PENDING_LIMIT => ['status' => 'warn', 'message' => __('booking_portal.outcome.pending_limit')],
            R::UPCOMING_LIMIT => ['status' => 'warn', 'message' => __('booking_portal.outcome.upcoming_limit')],
            R::RATE_LIMITED => ['status' => 'warn', 'message' => __('booking_portal.outcome.rate_limited')],
            R::INVALID_INPUT => ['status' => 'error', 'message' => (string) collect($result->errors)->flatten()->first() ?: __('booking_portal.outcome.invalid')],
            default => ['status' => 'error', 'message' => __('booking_portal.outcome.closed')],
        };

        if ($result->created() || $result->status === R::REPLAYED) {
            $this->time = null;
            $this->consent = false;
            $this->idempotencyKey = '';
        }

        if ($result->status === R::SLOT_UNAVAILABLE) {
            $this->time = null;
        }
    }

    // ─── My bookings ─────────────────────────────────────────────────────────

    public function cancelRequest(int $requestId): void
    {
        $viewer = auth()->user();
        $result = $viewer instanceof User ? app(CancelBookingRequestByPatientAction::class)->executeForPortal($requestId, $viewer) : null;

        $this->notifyCancel($result);
    }

    public function cancelAppointment(int $requestId): void
    {
        $viewer = auth()->user();
        $result = $viewer instanceof User ? app(CancelAppointmentByPatientAction::class)->executeForPortal($requestId, $viewer) : null;

        $this->notifyCancel($result);
    }

    private function notifyCancel(?ManageCancelResult $result): void
    {
        $notification = Notification::make();

        // Already cancelled by the clinic, or a request that ran out first: said as it is, never as "Cancelled".
        match (true) {
            $result?->cancelledBy === ManageCancelResult::BY_CLINIC => $notification->title(__('booking.manage.notice_clinic_cancelled'))->warning(),
            $result?->cancelled() === true => $notification->title(__('booking_portal.cancelled'))->success(),
            $result?->status === ManageCancelResult::EXPIRED => $notification->title(__('booking.manage.lead_expired'))->warning(),
            default => $notification->title(__('booking_portal.cannot_cancel'))->warning(),
        };

        $notification->send();
    }

    // ─── Data for the view ───────────────────────────────────────────────────

    /**
     * @return list<array{therapist: User, patients: list<array{id: int, name: string}>, locations: list<\App\Domains\Therapists\Models\TherapistLocation>}>
     */
    public function options(): array
    {
        $viewer = auth()->user();

        return $viewer instanceof User ? app(BookingPortalService::class)->bookableTherapists($viewer) : [];
    }

    /**
     * @return array{therapist: User, patients: list<array{id: int, name: string}>, locations: list<\App\Domains\Therapists\Models\TherapistLocation>}|null
     */
    public function selectedOption(): ?array
    {
        foreach ($this->options() as $option) {
            if ($option['therapist']->id === $this->therapistId) {
                return $option;
            }
        }

        return null;
    }

    /**
     * Days with a slot from today to the end of the horizon, and the slots of the chosen day.
     *
     * @return array{days: list<string>, slots: list<array{start: string, label: string}>, zone: string, duration: int}
     */
    public function schedule(): array
    {
        $empty = ['days' => [], 'slots' => [], 'zone' => '', 'duration' => 0];

        if ($this->therapistId === null || $this->locationId === null || $this->selectedOption() === null) {
            return $empty;
        }

        if (! BookingRateLimits::attemptSlots(BookingRateLimits::ipHash(request()->ip()))) {
            return $empty;
        }

        $availability = app(IAvailabilityService::class);
        $zone = app(IAppointmentClock::class)->practiceZone($this->therapistId);
        $today = CarbonImmutable::now($zone)->startOfDay();
        $days = $availability->availableDates($this->therapistId, $this->locationId, BookingPatientType::Returning, $today->toDateString(), $today->addDays(90)->toDateString());

        $slots = [];
        $label = '';
        $duration = 0;

        if ($this->date !== null && in_array($this->date, $days, true)) {
            foreach ($availability->slotsForDate(new SlotQueryData($this->therapistId, $this->locationId, $this->date, BookingPatientType::Returning)) as $slot) {
                $slots[] = ['start' => $slot->startTime, 'label' => BookingPatientDate::time($slot->startTime)];
                $label = $slot->zoneLabel;
                $duration = $slot->durationMin;
            }
        }

        return ['days' => $days, 'slots' => $slots, 'zone' => $label, 'duration' => $duration];
    }

    /**
     * A day in the picker, in the app language: "Wednesday 4 November", Levantine month names in Arabic.
     */
    public function dayLabel(string $date): string
    {
        return BookingPatientDate::day(CarbonImmutable::parse($date));
    }

    /**
     * A booking's date and time in the list: "Wed 4 Nov 2026, 10:00 AM" in English.
     */
    public function whenLabel(CarbonInterface $date, string $time): string
    {
        return BookingPatientDate::shortDay($date).' '.$date->format('Y').', '.BookingPatientDate::time($time);
    }

    /**
     * Viewers' own and dependents' appointments, then the requests sent from their phone that have no
     * appointment yet (BookingPortalService::requestsFor()).
     *
     * @return list<array{request: \App\Domains\Booking\Models\BookingRequest, view: \App\Domains\Booking\DTO\ManageLinkView, patientName: ?string}>
     */
    public function myBookings(): array
    {
        $viewer = auth()->user();

        return $viewer instanceof User ? app(BookingPortalService::class)->requestsFor($viewer) : [];
    }
}
