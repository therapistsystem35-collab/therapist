<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Booking\Actions\BlockBookingPhoneAction;
use App\Domains\Booking\Actions\ResetStrikesAction;
use App\Domains\Booking\Interface\IStrikeRepository;
use App\Domains\Booking\Services\BookingPhoneService;
use App\Http\Controllers\Api\Physio\Support\PhysioRecords;
use App\Http\Resources\MutationResultResource;
use App\Http\Resources\Physio\PatientProfile\BookingStrikesResource;
use Illuminate\Http\JsonResponse;

/**
 * Online booking no-shows (spec 14.4): read on the patient profile, reset there or from a row of the
 * booking requests sheet. Only the signed in therapist's own strikes are read or changed; another therapist's
 * patient is 403. While online
 * booking is off, `show` answers `available: false` for anyone signed in, and the card stays hidden.
 */
final class PhysioBookingStrikesController
{
    public function __construct(
        private readonly BookingPhoneService $phones,
        private readonly IStrikeRepository $strikes,
        private readonly ResetStrikesAction $reset,
        private readonly PhysioRecords $records,
    ) {}

    public function show(string $patient): JsonResponse
    {
        if (! (bool) config('booking.enabled')) {
            return (new BookingStrikesResource(available: false, strikes: 0))->response();
        }

        $therapistId = (int) PhysioRecords::therapist()->id;
        $hash = $this->phones->patientPhoneHash($therapistId, (int) $this->records->patient($patient)->id);

        return (new BookingStrikesResource(
            available: $hash !== null,
            strikes: $hash !== null ? $this->strikes->countFor($therapistId, $hash) : 0,
        ))->response();
    }

    public function resetForPatient(string $patient): JsonResponse
    {
        PhysioRecords::therapist();

        return $this->result($this->reset->execute(patientId: (int) $this->records->patient($patient, 'update')->id));
    }

    public function resetForRequest(string $bookingRequest): JsonResponse
    {
        PhysioRecords::therapist();

        return $this->result($this->reset->execute(bookingRequestId: EncryptedId::decode($bookingRequest)));
    }

    /**
     * "Block this number" on a pending row (v1.8): puts the request's phone on this therapist's blocklist. Answers
     * `{blocked}`: true when it was added now, false when it was already there or the request is not theirs.
     */
    public function blockForRequest(string $bookingRequest, BlockBookingPhoneAction $block): JsonResponse
    {
        PhysioRecords::therapist();

        return MutationResultResource::of(['blocked' => $block->execute(EncryptedId::decode($bookingRequest))]);
    }

    private function result(int $removed): JsonResponse
    {
        return MutationResultResource::of(['removed' => $removed]);
    }
}
