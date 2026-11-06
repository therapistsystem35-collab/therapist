<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Booking\DTO\BookingFlowContext;
use App\Domains\Booking\DTO\CreateBookingRequestResult as R;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Therapists\Models\TherapistLocation;
use Carbon\CarbonImmutable;

/**
 * What the done screen of the public flow shows (spec 7.1 step 6, 13.1), kept in the session by the
 * controller so a refresh or a replay shows the same screen.
 *
 * A real submit reads date, time, length and place the way the manage page reads them: the appointment's
 * once there is one. A submit that created nothing but must look like it did (a bot, an unproven new
 * patient phone with a request already waiting, or one at the created per phone limit; spec 15.4 item 1,
 * edge 55) gets the screen of a real pending request from the picks in the session: the same length row
 * (the length a new request would store), directions, clinic phone and manage link box. Its link carries a
 * decoy token (BookingTokenService::decoy) of the same shape, which opens the page an unknown token opens.
 * The token of a request that already exists is never put on a decoy screen.
 */
final class BookingDoneScreenService
{
    public function __construct(
        private readonly BookingManageLinkService $manageLinks,
        private readonly BookingPublicPageService $pages,
        private readonly BookingTokenService $tokens,
    ) {}

    /**
     * A submit that created a request or booking, or the replay of one.
     *
     * @return array<string, mixed>
     */
    public function forResult(R $result, BookingFlowContext $flow): array
    {
        $request = $result->request;
        $confirmed = $result->status === R::CONFIRMED
            || ($result->status === R::REPLAYED && $request?->status === BookingRequestStatus::Accepted);
        $view = $request !== null ? $this->manageLinks->viewForRequest($request) : null;
        $known = $view?->date !== null;
        $place = $known ? $view->location : $flow->location;

        return $this->payload(
            $flow,
            $confirmed ? 'confirmed' : 'pending',
            $known ? $view->date->toDateString() : (string) $flow->state->date(),
            $known ? (string) $view->time : substr((string) $flow->state->time(), 0, 5),
            $known ? $view->durationMin : (int) ($request?->duration_min ?? $this->duration($flow)),
            $place,
            $result->plainToken,
        );
    }

    /**
     * The screen of a real pending request for a submit that created nothing. Call it with the booking's
     * idempotency key still in the session: the decoy is derived from it.
     *
     * @return array<string, mixed>
     */
    public function decoy(BookingFlowContext $flow): array
    {
        return $this->payload(
            $flow,
            'pending',
            (string) ($flow->state->date() ?? CarbonImmutable::now()->toDateString()),
            substr((string) $flow->state->time(), 0, 5),
            $this->duration($flow),
            $flow->location,
            $this->tokens->decoy($flow->therapistId.'|'.$flow->state->idempotencyKey()),
        );
    }

    /**
     * The length a request of this patient type stores (spec 6.2.3).
     */
    private function duration(BookingFlowContext $flow): int
    {
        return $flow->state->patientType() === BookingPatientType::Returning
            ? (int) $flow->settings->returning_duration_min
            : (int) $flow->settings->new_duration_min;
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(BookingFlowContext $flow, string $status, string $date, string $time, int $duration, ?TherapistLocation $place, ?string $token): array
    {
        return [
            'status' => $status,
            'date' => $date,
            'time' => $time,
            'duration' => $duration,
            'location_id' => $place !== null ? (int) $place->id : null,
            'location_name' => (string) ($place?->name ?? ''),
            'location_address' => (string) ($place?->address ?? ''),
            'directions_url' => $place !== null ? $this->pages->directionsUrl($place) : null,
            'clinic_phone' => $this->pages->clinicPhoneInternational($flow->therapist, $place),
            'token' => $token,
        ];
    }
}
