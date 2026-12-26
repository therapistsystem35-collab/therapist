<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Patient;

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Services\AppointmentClock;
use App\Domains\Booking\Actions\CancelAppointmentByPatientAction;
use App\Domains\Booking\Actions\CancelBookingRequestByPatientAction;
use App\Domains\Booking\Actions\ChangeAppointmentByPatientAction;
use App\Domains\Booking\Actions\CreateBookingRequestAction;
use App\Domains\Booking\DTO\CreateBookingRequestData;
use App\Domains\Booking\DTO\SlotQueryData;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Interface\Services\IAvailabilityService;
use App\Domains\Booking\Presentation\BookingPortalCopy;
use App\Domains\Booking\Requests\PatientBookingRules;
use App\Domains\Booking\Services\BookingOpenState;
use App\Domains\Booking\Services\BookingPortalService;
use App\Domains\Booking\Support\BookingRateLimits;
use App\Domains\Users\Models\User;
use App\Http\Controllers\Api\Patient\Support\PatientRecords;
use App\Http\Resources\MutationResultResource;
use App\Http\Resources\Patient\Booking\BookingDaysResource;
use App\Http\Resources\Patient\Booking\BookingOptionsResource;
use App\Http\Resources\Patient\Booking\BookingRowsResource;
use App\Http\Resources\Patient\Booking\BookingSlotsResource;
use App\Support\Localization\PublicLocale;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Patient "Book appointment".
 * Copy is translated on the server so en/ar stay the booking_portal strings. A location the viewer may
 * not book, or too many slot lookups, answers no days / no slots rather than an error.
 */
final class PatientBookingController
{
    public function options(BookingPortalService $portal, BookingOpenState $openState): JsonResponse
    {
        // Paused, no therapist is bookable and the empty state says online booking is back soon.
        return (new BookingOptionsResource($portal->bookableTherapists(PatientRecords::viewer()), $openState->platformPaused()))->response();
    }

    public function days(Request $request, BookingPortalService $portal, IAvailabilityService $availability, AppointmentClock $clock): JsonResponse
    {
        $viewer = PatientRecords::viewer();
        $validated = $request->validate(PatientBookingRules::days());
        $therapistId = EncryptedId::decode($validated['therapistId']);
        $locationId = EncryptedId::decode($validated['locationId']);

        if (! $this->mayLookUp($request, $portal, $viewer, $therapistId, $locationId)) {
            return (new BookingDaysResource([]))->response();
        }

        $today = CarbonImmutable::now($clock->practiceZone($therapistId))->startOfDay();

        return (new BookingDaysResource($availability->availableDates(
            $therapistId,
            $locationId,
            BookingPatientType::Returning,
            $today->toDateString(),
            $today->addDays(90)->toDateString(),
        )))->response();
    }

    public function slots(Request $request, BookingPortalService $portal, IAvailabilityService $availability): JsonResponse
    {
        $viewer = PatientRecords::viewer();
        $validated = $request->validate(PatientBookingRules::slots());
        $therapistId = EncryptedId::decode($validated['therapistId']);
        $locationId = EncryptedId::decode($validated['locationId']);

        if (! $this->mayLookUp($request, $portal, $viewer, $therapistId, $locationId)) {
            return (new BookingSlotsResource([]))->response();
        }

        return (new BookingSlotsResource($availability->slotsForDate(
            new SlotQueryData($therapistId, $locationId, $validated['date'], BookingPatientType::Returning),
        )))->response();
    }

    /** Answers the outcome (`status` ok / warn / error, `message`) and which inputs the page clears. */
    public function store(Request $request, CreateBookingRequestAction $bookings): JsonResponse
    {
        $viewer = PatientRecords::viewer();
        $validated = $request->validate(PatientBookingRules::store());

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

        return MutationResultResource::of([...BookingPortalCopy::outcome($result), 'saved' => BookingPortalCopy::saved($result)]);
    }

    public function mine(BookingPortalService $portal, ChangeAppointmentByPatientAction $change): JsonResponse
    {
        $viewer = PatientRecords::viewer();

        // "Change time" follows the manage link's rules (cutoff, returning, not blocked, change limit).
        $rows = array_map(static fn (array $row): array => [
            ...$row,
            'canChange' => ! $row['readOnly'] && $change->allowed($row['view']),
            'changeLimitReached' => ! $row['readOnly'] && $change->limitReached($row['view']),
        ], $portal->requestsFor($viewer));

        return (new BookingRowsResource($rows, $viewer->fullName()))->response();
    }

    /** Answers the toast (`title`, `status` success / warning) and `retry` when the old time was kept. */
    public function changeAppointment(Request $request, string $bookingRequest, ChangeAppointmentByPatientAction $change): JsonResponse
    {
        $viewer = PatientRecords::viewer();
        $validated = $request->validate(PatientBookingRules::change());

        return MutationResultResource::of(BookingPortalCopy::changeToast($change->executeForPortal(
            EncryptedId::decode($bookingRequest),
            $viewer,
            EncryptedId::decode($validated['locationId']),
            $validated['date'],
            $validated['time'],
        )));
    }

    /** Answers the toast (`title`, `status` success / warning). */
    public function cancelRequest(string $bookingRequest, CancelBookingRequestByPatientAction $cancel): JsonResponse
    {
        $viewer = PatientRecords::viewer();

        return MutationResultResource::of(BookingPortalCopy::cancelToast($cancel->executeForPortal(EncryptedId::decode($bookingRequest), $viewer)));
    }

    /** Answers the toast (`title`, `status` success / warning). */
    public function cancelAppointment(string $bookingRequest, CancelAppointmentByPatientAction $cancel): JsonResponse
    {
        $viewer = PatientRecords::viewer();

        return MutationResultResource::of(BookingPortalCopy::cancelToast($cancel->executeForPortal(EncryptedId::decode($bookingRequest), $viewer)));
    }

    private function mayLookUp(Request $request, BookingPortalService $portal, User $viewer, int $therapistId, int $locationId): bool
    {
        return $portal->offers($viewer, $therapistId, $locationId)
            && BookingRateLimits::attemptSlots(BookingRateLimits::ipHash($request->ip()));
    }
}
