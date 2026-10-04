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
use App\Domains\Booking\Support\BookingRateLimits;
use App\Domains\Users\Models\User;
use App\Support\Localization\PublicLocale;
use BackedEnum;
use Carbon\CarbonImmutable;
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
 * Their own requests and appointments are listed below, with cancel where allowed.
 */
class BookAppointment extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    protected static ?string $slug = 'book-appointment';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.patient.pages.book-appointment';

    protected static ?string $title = 'Book appointment';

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

    public function getBreadcrumbs(): array
    {
        return [Reports::getUrl(panel: 'patient') => 'Home', null => 'Book appointment'];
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
            R::CONFIRMED => ['status' => 'ok', 'message' => 'Your appointment is confirmed. The details come on WhatsApp.'],
            R::PENDING => ['status' => 'ok', 'message' => 'Request sent, waiting for approval. The clinic answers on WhatsApp.'],
            R::REPLAYED => ['status' => 'ok', 'message' => 'This booking was already sent.'],
            R::SLOT_UNAVAILABLE => ['status' => 'warn', 'message' => 'This time was just taken. Pick another time.'],
            R::BLOCKED => ['status' => 'error', 'message' => 'Online booking is not available for this number. Please contact the clinic directly.'],
            R::PENDING_LIMIT => ['status' => 'warn', 'message' => 'You already have a request waiting. Wait for the answer or call the clinic.'],
            R::UPCOMING_LIMIT => ['status' => 'warn', 'message' => 'You have the most upcoming bookings allowed. To book more, please call the clinic.'],
            R::LINK_PAUSED => ['status' => 'warn', 'message' => 'The clinic is not accepting new requests right now. Please try again later or call the clinic.'],
            R::RATE_LIMITED => ['status' => 'warn', 'message' => 'Too many attempts. Please wait a few minutes.'],
            R::INVALID_INPUT => ['status' => 'error', 'message' => (string) collect($result->errors)->flatten()->first() ?: 'Please check your choices.'],
            default => ['status' => 'error', 'message' => 'This clinic is not taking online bookings right now. Please call to book.'],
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

        match (true) {
            $result?->cancelled() === true => $notification->title('Cancelled')->success(),
            default => $notification->title('This can no longer be cancelled here. Please contact the clinic.')->warning(),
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
                $slots[] = ['start' => $slot->startTime, 'label' => CarbonImmutable::createFromFormat('H:i', $slot->startTime)->format('g:i A')];
                $label = $slot->zoneLabel;
                $duration = $slot->durationMin;
            }
        }

        return ['days' => $days, 'slots' => $slots, 'zone' => $label, 'duration' => $duration];
    }

    /**
     * @return list<array{request: \App\Domains\Booking\Models\BookingRequest, view: \App\Domains\Booking\DTO\ManageLinkView}>
     */
    public function myBookings(): array
    {
        $viewer = auth()->user();

        return $viewer instanceof User ? app(BookingPortalService::class)->requestsFor($viewer) : [];
    }
}
