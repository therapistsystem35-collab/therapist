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
use App\Domains\Booking\Services\BookingOpenState;
use App\Domains\Booking\Services\BookingPortalService;
use App\Domains\Booking\Support\BookingRateLimits;
use App\Domains\Users\Models\User;
use App\Http\Controllers\Api\Patient\Support\PatientRecords;
use App\Http\Data\Patient\Booking\BookingDaysData;
use App\Http\Data\Patient\Booking\BookingDaysQueryData;
use App\Http\Data\Patient\Booking\BookingOptionsData;
use App\Http\Data\Patient\Booking\BookingRowsData;
use App\Http\Data\Patient\Booking\BookingSlotsData;
use App\Http\Data\Patient\Booking\BookingSlotsQueryData;
use App\Http\Data\Patient\Booking\ChangeBookingData;
use App\Http\Data\Patient\Booking\StoreBookingData;
use App\Http\Resources\MutationResultResource;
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
    public function options(Request $request, BookingPortalService $portal, BookingOpenState $openState): BookingOptionsData
    {
        // Paused, no therapist is bookable and the empty state says online booking is back soon.
        return BookingOptionsData::forViewer($portal->bookableTherapists(PatientRecords::viewer()), $openState->platformPaused(), $request)->wrap('data');
    }

    public function days(Request $request, BookingDaysQueryData $query, BookingPortalService $portal, IAvailabilityService $availability, AppointmentClock $clock): BookingDaysData
    {
        $viewer = PatientRecords::viewer();
        $therapistId = EncryptedId::decode($query->therapistId);
        $locationId = EncryptedId::decode($query->locationId);

        if (! $this->mayLookUp($request, $portal, $viewer, $therapistId, $locationId)) {
            return BookingDaysData::forDays([])->wrap('data');
        }

        $today = CarbonImmutable::now($clock->practiceZone($therapistId))->startOfDay();

        return BookingDaysData::forDays($availability->availableDates(
            $therapistId,
            $locationId,
            BookingPatientType::Returning,
            $today->toDateString(),
            $today->addDays(90)->toDateString(),
        ))->wrap('data');
    }

    public function slots(Request $request, BookingSlotsQueryData $query, BookingPortalService $portal, IAvailabilityService $availability): BookingSlotsData
    {
        $viewer = PatientRecords::viewer();
        $therapistId = EncryptedId::decode($query->therapistId);
        $locationId = EncryptedId::decode($query->locationId);

        if (! $this->mayLookUp($request, $portal, $viewer, $therapistId, $locationId)) {
            return BookingSlotsData::forSlots([])->wrap('data');
        }

        return BookingSlotsData::forSlots($availability->slotsForDate(
            new SlotQueryData($therapistId, $locationId, $query->date, BookingPatientType::Returning),
        ))->wrap('data');
    }

    /** Answers the outcome (`status` ok / warn / error, `message`) and which inputs the page clears. */
    public function store(Request $request, StoreBookingData $input, CreateBookingRequestAction $bookings): JsonResponse
    {
        $viewer = PatientRecords::viewer();

        $result = $bookings->executeForPortal(new CreateBookingRequestData(
            therapistId: EncryptedId::decode($input->therapistId),
            therapistLocationId: EncryptedId::decode($input->locationId),
            date: $input->date,
            startTime: $input->time,
            patientType: BookingPatientType::Returning,
            patientId: filled($input->patientId) ? EncryptedId::decode((string) $input->patientId) : null,
            fullName: null,
            consent: $input->consent,
            idempotencyKey: $input->idempotencyKey,
            turnstileToken: '',
            honeypot: null,
            ip: $request->ip(),
            locale: PublicLocale::normalize(app()->getLocale()),
        ), $viewer);

        return MutationResultResource::of([...BookingPortalCopy::outcome($result), 'saved' => BookingPortalCopy::saved($result)]);
    }

    public function mine(Request $request, BookingPortalService $portal, ChangeAppointmentByPatientAction $change): BookingRowsData
    {
        $viewer = PatientRecords::viewer();

        // "Change time" follows the manage link's rules (cutoff, returning, not blocked, change limit).
        $rows = array_map(static fn (array $row): array => [
            ...$row,
            'canChange' => ! $row['readOnly'] && $change->allowed($row['view']),
            'changeLimitReached' => ! $row['readOnly'] && $change->limitReached($row['view']),
        ], $portal->requestsFor($viewer));

        return BookingRowsData::forViewer($rows, $viewer->fullName(), $request)->wrap('data');
    }

    /** Answers the toast (`title`, `status` success / warning) and `retry` when the old time was kept. */
    public function changeAppointment(ChangeBookingData $input, string $bookingRequest, ChangeAppointmentByPatientAction $change): JsonResponse
    {
        $viewer = PatientRecords::viewer();

        return MutationResultResource::of(BookingPortalCopy::changeToast($change->executeForPortal(
            EncryptedId::decode($bookingRequest),
            $viewer,
            EncryptedId::decode($input->locationId),
            $input->date,
            $input->time,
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
