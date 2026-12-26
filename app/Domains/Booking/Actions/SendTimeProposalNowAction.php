<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Domains\Appointments\Support\CalendarRealtime;
use App\Domains\Booking\DTO\TimeProposalResult as R;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Interface\IBookingRequestRepository;
use App\Domains\Booking\Jobs\SendBookingTimeProposalJob;
use App\Domains\Booking\Services\BookingLockService;
use App\Domains\Booking\Support\ResolvesBookingTherapist;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * "Send now": the therapist does not wait for the delay. The draft is made due and its send runs at once, with the
 * same checks and the same once-only guard as the delayed one.
 */
final class SendTimeProposalNowAction
{
    use ResolvesBookingTherapist;

    public function __construct(
        private readonly BookingLockService $lock,
        private readonly IBookingRequestRepository $requests,
    ) {}

    public function execute(int $requestId): R
    {
        $therapist = $this->therapist();
        $therapistId = (int) $therapist->id;

        $result = DB::transaction(function () use ($requestId, $therapist, $therapistId): R {
            $this->lock->acquireForTherapist($therapistId);

            $request = $this->requests->findForUpdate($requestId);

            if ($request === null || (int) $request->therapist_id !== $therapistId) {
                return new R(R::ALREADY_HANDLED, __('booking.sheet.error_handled'));
            }

            Gate::forUser($therapist)->authorize('decide', $request);

            // Nothing waiting to go: already sent, withdrawn or answered.
            if ($request->status !== BookingRequestStatus::TimeProposed || $request->proposal_dispatch_at === null) {
                return new R(R::ALREADY_HANDLED, __('booking.sheet.error_handled'));
            }

            $request->forceFill(['proposal_dispatch_at' => CarbonImmutable::now()]);
            $this->requests->save($request);

            $version = (int) $request->proposal_version;
            DB::afterCommit(fn () => SendBookingTimeProposalJob::dispatch($requestId, $version));

            return new R(R::SENT, __('booking.proposal.sent'));
        });

        if ($result->ok()) {
            CalendarRealtime::bump($therapistId);
        }

        return $result;
    }
}
