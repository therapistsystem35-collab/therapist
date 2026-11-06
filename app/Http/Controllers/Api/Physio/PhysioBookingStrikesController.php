<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Booking\Actions\ResetStrikesAction;
use App\Domains\Booking\Interface\IStrikeRepository;
use App\Domains\Booking\Services\BookingPhoneService;
use App\Http\Controllers\Api\Physio\Support\PhysioRecords;
use App\Http\Resources\MutationResultResource;
use App\Http\Resources\Physio\PatientProfile\BookingStrikesResource;
use Illuminate\Http\JsonResponse;

/**
 * Online booking no-shows (spec 14.4): read on the patient profile, reset there or from a row of the
 * booking requests sheet. Only the signed in therapist's own strikes are read or changed. While online
 * booking is off, `show` answers `available: false` for anyone signed in, and the card stays hidden.
 */
final class PhysioBookingStrikesController
{
    public function __construct(
        private readonly BookingPhoneService $phones,
        private readonly IStrikeRepository $strikes,
        private readonly ResetStrikesAction $reset,
    ) {}

    public function show(string $patient): JsonResponse
    {
        if (! (bool) config('booking.enabled')) {
            return (new BookingStrikesResource(available: false, strikes: 0))->response();
        }

        $therapistId = (int) PhysioRecords::therapist()->id;
        $hash = $this->phones->patientPhoneHash($therapistId, $this->ownedPatientId($patient));

        return (new BookingStrikesResource(
            available: $hash !== null,
            strikes: $hash !== null ? $this->strikes->countFor($therapistId, $hash) : 0,
        ))->response();
    }

    public function resetForPatient(string $patient): JsonResponse
    {
        PhysioRecords::therapist();

        return $this->result($this->reset->execute(patientId: $this->ownedPatientId($patient)));
    }

    public function resetForRequest(string $bookingRequest): JsonResponse
    {
        PhysioRecords::therapist();

        return $this->result($this->reset->execute(bookingRequestId: EncryptedId::decode($bookingRequest)));
    }

    /** 404 for a patient that is not the signed in therapist's. */
    private function ownedPatientId(string $patient): int
    {
        $patientId = EncryptedId::decode($patient);
        abort_unless($this->phones->isTherapistPatient((int) auth()->id(), $patientId), 404);

        return $patientId;
    }

    private function result(int $removed): JsonResponse
    {
        return MutationResultResource::of([
            'removed' => $removed,
            'message' => $removed > 0 ? __('booking.sheet.notify_strikes_reset') : __('booking.sheet.notify_no_strikes'),
        ]);
    }
}
