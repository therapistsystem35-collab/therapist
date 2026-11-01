<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Patient;

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Interface\Services\IAppointmentClock;
use App\Domains\Booking\Actions\CancelAppointmentByPatientAction;
use App\Domains\Booking\Actions\CancelBookingRequestByPatientAction;
use App\Domains\Booking\Actions\CreateBookingRequestAction;
use App\Domains\Booking\DTO\CreateBookingRequestData;
use App\Domains\Booking\DTO\CreateBookingRequestResult as R;
use App\Domains\Booking\DTO\ManageCancelResult;
use App\Domains\Booking\DTO\ManageLinkView;
use App\Domains\Booking\DTO\SlotQueryData;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Interface\Services\IAvailabilityService;
use App\Domains\Booking\Services\BookingPortalService;
use App\Domains\Booking\Support\BookingPatientDate;
use App\Domains\Booking\Support\BookingRateLimits;
use App\Domains\Users\Models\User;
use App\Support\Localization\PublicLocale;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Patient "Book appointment" (Filament Patient/Pages/BookAppointment).
 * Copy is translated on the server so en/ar stay the booking_portal strings.
 */
final class PatientBookingController
{
    public function options(Request $request, BookingPortalService $portal): JsonResponse
    {
        $this->ensureEnabled();
        $viewer = $this->viewer($request);

        $therapists = array_map(function (array $option): array {
            return [
                'id' => EncryptedId::encode((int) $option['therapist']->id),
                'name' => $option['therapist']->fullName(),
                'patients' => array_map(fn (array $patient): array => [
                    'id' => EncryptedId::encode((int) $patient['id']),
                    'name' => $patient['name'],
                    'fileNo' => $patient['fileNo'],
                    'label' => $patient['fileNo'] !== ''
                        ? __('booking_portal.patient_with_file', ['name' => $patient['name'], 'file' => $patient['fileNo']])
                        : $patient['name'],
                ], $option['patients']),
                'locations' => array_map(fn ($location): array => [
                    'id' => EncryptedId::encode((int) $location->id),
                    'name' => (string) $location->name,
                ], $option['locations']),
            ];
        }, $portal->bookableTherapists($viewer));

        return response()->json(['data' => ['therapists' => $therapists, 'copy' => $this->copy()]]);
    }

    public function days(Request $request, BookingPortalService $portal, IAvailabilityService $availability, IAppointmentClock $clock): JsonResponse
    {
        $this->ensureEnabled();
        $viewer = $this->viewer($request);
        $validated = $request->validate([
            'therapistId' => ['required', 'string'],
            'locationId' => ['required', 'string'],
        ]);

        $therapistId = EncryptedId::decode($validated['therapistId']);
        $locationId = EncryptedId::decode($validated['locationId']);

        if ($this->offered($portal, $viewer, $therapistId, $locationId) === null || ! BookingRateLimits::attemptSlots(BookingRateLimits::ipHash($request->ip()))) {
            return response()->json(['data' => ['days' => []]]);
        }

        $today = CarbonImmutable::now($clock->practiceZone($therapistId))->startOfDay();
        $days = $availability->availableDates($therapistId, $locationId, BookingPatientType::Returning, $today->toDateString(), $today->addDays(90)->toDateString());

        return response()->json([
            'data' => [
                'days' => array_map(fn (string $day): array => [
                    'date' => $day,
                    'label' => BookingPatientDate::day(CarbonImmutable::parse($day)),
                ], $days),
            ],
        ]);
    }

    public function slots(Request $request, BookingPortalService $portal, IAvailabilityService $availability): JsonResponse
    {
        $this->ensureEnabled();
        $viewer = $this->viewer($request);
        $validated = $request->validate([
            'therapistId' => ['required', 'string'],
            'locationId' => ['required', 'string'],
            'date' => ['required', 'date_format:Y-m-d'],
        ]);

        $therapistId = EncryptedId::decode($validated['therapistId']);
        $locationId = EncryptedId::decode($validated['locationId']);
        $empty = ['zone' => '', 'duration' => 0, 'slots' => []];

        if ($this->offered($portal, $viewer, $therapistId, $locationId) === null || ! BookingRateLimits::attemptSlots(BookingRateLimits::ipHash($request->ip()))) {
            return response()->json(['data' => $empty]);
        }

        $slots = [];
        $zone = '';
        $duration = 0;

        foreach ($availability->slotsForDate(new SlotQueryData($therapistId, $locationId, $validated['date'], BookingPatientType::Returning)) as $slot) {
            $slots[] = ['start' => $slot->startTime, 'label' => BookingPatientDate::time($slot->startTime)];
            $zone = $slot->zoneLabel;
            $duration = $slot->durationMin;
        }

        return response()->json(['data' => ['zone' => $zone, 'duration' => $duration, 'slots' => $slots]]);
    }

    public function store(Request $request, CreateBookingRequestAction $bookings): JsonResponse
    {
        $this->ensureEnabled();
        $viewer = $this->viewer($request);
        $validated = $request->validate([
            'therapistId' => ['required', 'string'],
            'locationId' => ['required', 'string'],
            'patientId' => ['nullable', 'string'],
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
            'consent' => ['required', 'boolean'],
            'idempotencyKey' => ['required', 'uuid'],
        ]);

        $result = $bookings->executeForPortal(new CreateBookingRequestData(
            therapistId: EncryptedId::decode($validated['therapistId']),
            therapistLocationId: EncryptedId::decode($validated['locationId']),
            date: $validated['date'],
            startTime: $validated['time'],
            patientType: BookingPatientType::Returning,
            patientId: filled($validated['patientId'] ?? null) ? EncryptedId::decode((string) $validated['patientId']) : null,
            fullName: null,
            consent: (bool) $validated['consent'],
            idempotencyKey: $validated['idempotencyKey'],
            turnstileToken: '',
            honeypot: null,
            ip: $request->ip(),
            locale: PublicLocale::normalize(app()->getLocale()),
        ), $viewer);

        $outcome = match ($result->status) {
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

        return response()->json(['data' => [
            ...$outcome,
            'clearTime' => $result->created() || $result->status === R::REPLAYED || $result->status === R::SLOT_UNAVAILABLE,
            'clearConsent' => $result->created() || $result->status === R::REPLAYED,
        ]]);
    }

    public function mine(Request $request, BookingPortalService $portal): JsonResponse
    {
        $this->ensureEnabled();
        $viewer = $this->viewer($request);
        $ownName = trim($viewer->fullName());

        $rows = array_map(function (array $row) use ($ownName): array {
            $view = $row['view'];
            $name = $view->therapist?->fullName() ?? '';
            $meta = ($view->date !== null ? '· ' : '').$name.($view->location !== null ? ' · '.$view->location->name : '');
            $patientName = $row['patientName'];

            return [
                'requestId' => EncryptedId::encode((int) $row['request']->id),
                'when' => $view->date !== null && $view->time !== null
                    ? BookingPatientDate::shortDay($view->date).' '.$view->date->format('Y').', '.BookingPatientDate::time($view->time)
                    : null,
                'forName' => filled($patientName) && trim((string) $patientName) !== $ownName ? (string) $patientName : null,
                'meta' => $meta,
                'state' => $view->state,
                'statusText' => $this->statusText($view->state),
                'insideCutoff' => $view->insideCutoff,
                'canCancelRequest' => $view->canCancelRequest,
                'canCancelAppointment' => $view->canCancelAppointment,
            ];
        }, $portal->requestsFor($viewer));

        return response()->json(['data' => ['rows' => $rows]]);
    }

    public function cancelRequest(Request $request, string $bookingRequest, CancelBookingRequestByPatientAction $cancel): JsonResponse
    {
        $this->ensureEnabled();
        $viewer = $this->viewer($request);

        return response()->json(['data' => $this->cancelToast($cancel->executeForPortal(EncryptedId::decode($bookingRequest), $viewer))]);
    }

    public function cancelAppointment(Request $request, string $bookingRequest, CancelAppointmentByPatientAction $cancel): JsonResponse
    {
        $this->ensureEnabled();
        $viewer = $this->viewer($request);

        return response()->json(['data' => $this->cancelToast($cancel->executeForPortal(EncryptedId::decode($bookingRequest), $viewer))]);
    }

    private function ensureEnabled(): void
    {
        abort_unless((bool) config('booking.enabled'), 404);
    }

    private function viewer(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->isPatient(), 403);

        return $user;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function offered(BookingPortalService $portal, User $viewer, int $therapistId, int $locationId): ?array
    {
        foreach ($portal->bookableTherapists($viewer) as $option) {
            if ((int) $option['therapist']->id !== $therapistId) {
                continue;
            }

            foreach ($option['locations'] as $location) {
                if ((int) $location->id === $locationId) {
                    return $option;
                }
            }
        }

        return null;
    }

    /**
     * @return array{title: string, status: string}
     */
    private function cancelToast(?ManageCancelResult $result): array
    {
        return match (true) {
            $result?->cancelledBy === ManageCancelResult::BY_CLINIC => ['title' => __('booking.manage.notice_clinic_cancelled'), 'status' => 'warning'],
            $result?->cancelled() === true => ['title' => __('booking_portal.cancelled'), 'status' => 'success'],
            $result?->status === ManageCancelResult::EXPIRED => ['title' => __('booking.manage.lead_expired'), 'status' => 'warning'],
            default => ['title' => __('booking_portal.cannot_cancel'), 'status' => 'warning'],
        };
    }

    private function statusText(string $state): string
    {
        return match ($state) {
            ManageLinkView::PENDING => __('booking_portal.status.pending'),
            ManageLinkView::CONFIRMED => __('booking_portal.status.confirmed'),
            ManageLinkView::PASSED => __('booking_portal.status.passed'),
            ManageLinkView::REJECTED, ManageLinkView::EXPIRED => __('booking_portal.status.not_confirmed'),
            ManageLinkView::VOIDED => __('booking_portal.status.voided'),
            ManageLinkView::CANCELLED_BY_PATIENT => __('booking_portal.status.cancelled_by_patient'),
            ManageLinkView::APPOINTMENT_CANCELLED => __('booking_portal.status.appointment_cancelled'),
            ManageLinkView::CLINIC_CANCELLED => __('booking.manage.status_clinic_cancelled'),
            ManageLinkView::COMPLETED => __('booking.manage.status_completed'),
            ManageLinkView::REASSIGNED => __('booking.manage.lead_reassigned'),
            default => __('booking_portal.status.closed'),
        };
    }

    /**
     * @return array<string, string>
     */
    private function copy(): array
    {
        return [
            'title' => __('booking_portal.title'),
            'home' => __('booking_portal.breadcrumb_home'),
            'back' => __('booking_portal.back'),
            'noneTitle' => __('booking_portal.none_title'),
            'noneLead' => __('booking_portal.none_lead'),
            'heading' => __('booking_portal.heading'),
            'therapist' => __('booking_portal.therapist'),
            'with' => __('booking_portal.with'),
            'who' => __('booking_portal.who'),
            'fileNumber' => __('booking_portal.file_number'),
            'location' => __('booking_portal.location'),
            'at' => __('booking_portal.at'),
            'day' => __('booking_portal.day'),
            'noDays' => __('booking_portal.no_days'),
            'pickDay' => __('booking_portal.pick_day'),
            'lengthZone' => __('booking_portal.length_zone'),
            'consent' => __('booking_portal.consent'),
            'confirm' => __('booking_portal.confirm'),
            'bookingsTitle' => __('booking_portal.bookings_title'),
            'forName' => __('booking_portal.for'),
            'startsSoon' => __('booking_portal.starts_soon'),
            'cancelRequest' => __('booking_portal.cancel_request'),
            'cancelRequestConfirm' => __('booking_portal.cancel_request_confirm'),
            'cancelAppointment' => __('booking_portal.cancel_appointment'),
            'cancelAppointmentConfirm' => __('booking_portal.cancel_appointment_confirm'),
        ];
    }
}
