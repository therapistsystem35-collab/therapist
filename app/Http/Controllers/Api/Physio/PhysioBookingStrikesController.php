<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Booking\Actions\ResetStrikesAction;
use App\Domains\Booking\Interface\IStrikeRepository;
use App\Domains\Booking\Services\BookingPhoneService;
use Illuminate\Http\JsonResponse;

/**
 * Online booking no-shows (spec 14.4): read on the patient profile, reset there or from a row of the
 * booking requests sheet. Only the signed in therapist's own strikes are read or changed.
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
            return response()->json(['data' => ['available' => false, 'strikes' => 0]]);
        }

        $therapistId = $this->therapistId();
        $patientId = $this->ownedPatientId($patient);
        $hash = $this->phones->patientPhoneHash($therapistId, $patientId);

        return response()->json(['data' => [
            'available' => $hash !== null,
            'strikes' => $hash !== null ? $this->strikes->countFor($therapistId, $hash) : 0,
        ]]);
    }

    public function resetForPatient(string $patient): JsonResponse
    {
        $this->therapistId();

        return $this->result($this->reset->execute(patientId: $this->ownedPatientId($patient)));
    }

    public function resetForRequest(string $bookingRequest): JsonResponse
    {
        $this->therapistId();

        return $this->result($this->reset->execute(bookingRequestId: EncryptedId::decode($bookingRequest)));
    }

    private function therapistId(): int
    {
        abort_unless((bool) config('booking.enabled'), 404);
        abort_unless(auth()->user()?->isPhysioTherapist() ?? false, 403);

        return (int) auth()->id();
    }

    private function ownedPatientId(string $patient): int
    {
        $patientId = EncryptedId::decode($patient);
        abort_unless($this->phones->isTherapistPatient((int) auth()->id(), $patientId), 404);

        return $patientId;
    }

    private function result(int $removed): JsonResponse
    {
        return response()->json([
            'removed' => $removed,
            'message' => $removed > 0 ? __('booking.sheet.notify_strikes_reset') : __('booking.sheet.notify_no_strikes'),
        ]);
    }
}
