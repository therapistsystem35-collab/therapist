<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Actions\GetTherapistAppointmentStatsAction;
use App\Domains\Booking\Actions\ProposeBookingTimeAction;
use App\Domains\Booking\Actions\SendTimeProposalNowAction;
use App\Domains\Booking\Actions\WithdrawTimeProposalAction;
use App\Domains\Booking\DTO\TimeProposalResult;
use App\Domains\Booking\Requests\BookingRequestDecisionRules;
use App\Domains\Booking\Services\BookingProposalTimes;
use App\Http\Resources\MutationResultResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * "Propose another time" on a waiting booking request: the times that can be offered, the offer, taking it back, and sending it before the delay is over. A request that is not the signed in therapist's answers like a handled one.
 */
final class PhysioBookingProposalController
{
    public function __construct(
        private readonly BookingProposalTimes $times,
        private readonly ProposeBookingTimeAction $proposeTime,
        private readonly WithdrawTimeProposalAction $withdrawProposal,
        private readonly SendTimeProposalNowAction $sendNow,
    ) {}

    public function times(Request $request, string $bookingRequest): JsonResponse
    {
        $validated = $request->validate(BookingRequestDecisionRules::times());
        $times = $this->times->for((int) auth()->id(), EncryptedId::decode($bookingRequest), $validated['date'] ?? null);

        if ($times === null) {
            throw ValidationException::withMessages(['request' => __('booking.sheet.error_handled')]);
        }

        return new JsonResponse(['data' => $times]);
    }

    public function propose(Request $request, string $bookingRequest): JsonResponse
    {
        $validated = $request->validate(BookingRequestDecisionRules::propose());

        return $this->answer($this->proposeTime->execute(EncryptedId::decode($bookingRequest), (string) $validated['date'], (string) $validated['time']));
    }

    public function withdraw(string $bookingRequest): JsonResponse
    {
        return $this->answer($this->withdrawProposal->execute(EncryptedId::decode($bookingRequest)));
    }

    public function sendNow(string $bookingRequest): JsonResponse
    {
        return $this->answer($this->sendNow->execute(EncryptedId::decode($bookingRequest)));
    }

    /** A refused one is a 422 on `request` with the reason. */
    private function answer(TimeProposalResult $result): JsonResponse
    {
        GetTherapistAppointmentStatsAction::forgetCache((int) auth()->id());

        if (! $result->ok()) {
            throw ValidationException::withMessages(['request' => $result->message]);
        }

        return MutationResultResource::of(['result' => $result->status, 'message' => $result->message]);
    }
}
