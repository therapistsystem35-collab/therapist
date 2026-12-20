<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicSite;

use App\Domains\Booking\Actions\AnswerTimeProposalAction;
use App\Domains\Booking\Actions\CancelAppointmentByPatientAction;
use App\Domains\Booking\Actions\CancelBookingRequestByPatientAction;
use App\Domains\Booking\Actions\ChangeAppointmentByPatientAction;
use App\Domains\Booking\DTO\ManageCancelResult;
use App\Domains\Booking\DTO\ManageChangeResult;
use App\Domains\Booking\DTO\ManageLinkView;
use App\Domains\Booking\DTO\TimeProposalResult;
use App\Domains\Booking\Enums\BookingScreen;
use App\Domains\Booking\Presentation\Screens\BareScreen;
use App\Domains\Booking\Presentation\Screens\ManageChangeScreen;
use App\Domains\Booking\Presentation\Screens\ManageScreen;
use App\Domains\Booking\Services\BookingManageLinkService;
use App\Domains\Booking\Support\BookingRateLimits;
use App\Http\Responses\BookingPageResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The patient's private page for one booking (spec 13). No login: the token in the URL is the
 * credential. An unknown, malformed or expired token gets one identical page. The page never shows
 * any other patient, and carries no tracking scripts. No referrer leaves it (BookingPublicPage
 * middleware). TheraLink sends no booking messages, so this page is where the patient reads the answer.
 */
final class BookingManageController
{
    public function __construct(
        private readonly BookingManageLinkService $links,
        private readonly CancelBookingRequestByPatientAction $cancelRequest,
        private readonly CancelAppointmentByPatientAction $cancelAppointment,
        private readonly ManageScreen $manage,
        private readonly BareScreen $bare,
        private readonly ChangeAppointmentByPatientAction $changeAppointment,
        private readonly ManageChangeScreen $changeScreen,
        private readonly AnswerTimeProposalAction $answerProposal,
    ) {}

    public function show(Request $request, string $token): Response|JsonResponse
    {
        return $this->render($request, $token, null);
    }

    /**
     * The Accept and Reject buttons of the time proposed message. Reads only: the page highlights the choice
     * and the patient confirms with the usual answer post.
     */
    public function choice(Request $request, string $token, string $choice): Response|JsonResponse
    {
        return $this->render($request, $token, $choice);
    }

    private function render(Request $request, string $token, ?string $choice): Response|JsonResponse
    {
        if (! BookingRateLimits::attemptManage(BookingRateLimits::ipHash($request->ip()))) {
            return $this->limited();
        }

        $view = $this->links->viewFor($token);

        if ($view->state === ManageLinkView::GONE) {
            return $this->gone();
        }

        return $this->page(BookingScreen::Manage, $this->manage->present($view, $token, $this->notice(), highlight: $choice));
    }

    /**
     * The confirm step before any cancel (spec 13.6).
     */
    public function confirm(Request $request, string $token, string $kind): Response|JsonResponse|RedirectResponse
    {
        // The same budget as the page itself: every route that looks a token up counts.
        if (! BookingRateLimits::attemptManage(BookingRateLimits::ipHash($request->ip()))) {
            return $this->limited();
        }

        $view = $this->links->viewFor($token);

        if ($view->state === ManageLinkView::GONE) {
            return $this->gone();
        }

        $allowed = $kind === 'request' ? $view->canCancelRequest : $view->canCancelAppointment;

        if (! $allowed) {
            return redirect()->route('booking.manage.show', ['token' => $token]);
        }

        return $this->page(BookingScreen::ManageConfirm, $this->manage->present($view, $token, $this->notice(), $kind));
    }

    public function cancel(Request $request, string $token, string $kind): Response|JsonResponse|RedirectResponse
    {
        if (! BookingRateLimits::attemptManage(BookingRateLimits::ipHash($request->ip()))) {
            return $this->limited();
        }

        $result = $kind === 'request'
            ? $this->cancelRequest->execute($token)
            : $this->cancelAppointment->execute($token);

        if ($result->status === ManageCancelResult::GONE) {
            return $this->gone();
        }

        $show = redirect()->route('booking.manage.show', ['token' => $token]);

        // The page itself now shows the expired state: there is nothing else to say.
        if ($result->status === ManageCancelResult::EXPIRED) {
            return $show;
        }

        return $show->with('manage_notice', $this->cancelNotice($result, $kind));
    }

    /**
     * Confirm or decline a proposed time. The page then shows where the booking stands; the notice says what
     * this answer did.
     */
    public function answer(Request $request, string $token, string $answer): Response|JsonResponse|RedirectResponse
    {
        if (! BookingRateLimits::attemptManage(BookingRateLimits::ipHash($request->ip()))) {
            return $this->limited();
        }

        $result = $this->answerProposal->execute($token, $answer === 'confirm', $request->filled('version') ? $request->integer('version') : null);
        $show = redirect()->route('booking.manage.show', ['token' => $token]);
        $notice = match ($result->status) {
            TimeProposalResult::CONFIRMED => 'proposal_confirmed',
            TimeProposalResult::DECLINED => 'proposal_declined',
            TimeProposalResult::SLOT_UNAVAILABLE => 'proposal_slot_gone',
            TimeProposalResult::CLOSED => 'proposal_closed',
            TimeProposalResult::ALREADY_HANDLED => 'proposal_answered',
            default => null,
        };

        // An expired one needs no notice: the page shows that state.
        return $notice !== null ? $show->with('manage_notice', $notice) : $show;
    }

    /**
     * The answer to a cancel. "The clinic has been told" only when this cancel told it: a second post says the
     * appointment is already cancelled, and one after the clinic cancelled says the clinic did.
     */
    private function cancelNotice(ManageCancelResult $result, string $kind): string
    {
        return match (true) {
            ! $result->cancelled() => 'not_allowed',
            $kind !== 'appointment' => 'request',
            $result->cancelledBy === ManageCancelResult::BY_CLINIC => 'clinic_cancelled',
            $result->wasAlreadyCancelled => 'appointment_already',
            default => 'appointment',
        };
    }

    /**
     * Pick a new time (decision 10).
     */
    public function change(Request $request, string $token): Response|JsonResponse|RedirectResponse
    {
        if (! BookingRateLimits::attemptManage(BookingRateLimits::ipHash($request->ip()))) {
            return $this->limited();
        }

        $view = $this->links->viewFor($token);

        if ($view->state === ManageLinkView::GONE) {
            return $this->gone();
        }

        if (! $this->changeAppointment->allowed($view)) {
            return redirect()->route('booking.manage.show', ['token' => $token]);
        }

        $location = $request->query('location');
        $date = $request->query('date');

        return $this->page(BookingScreen::ManageChange, $this->changeScreen->present(
            $view,
            $token,
            $this->notice(),
            is_numeric($location) ? (int) $location : null,
            is_string($date) ? $date : null,
        ));
    }

    public function applyChange(Request $request, string $token): Response|JsonResponse|RedirectResponse
    {
        if (! BookingRateLimits::attemptManage(BookingRateLimits::ipHash($request->ip()))) {
            return $this->limited();
        }

        $input = static fn (string $key): string => is_scalar($value = $request->input($key)) ? (string) $value : '';
        $result = $this->changeAppointment->execute($token, (int) $input('location'), $input('date'), $input('time'));

        if ($result->status === ManageChangeResult::GONE) {
            return $this->gone();
        }

        // A time that could not be taken goes back to the picker; the old time is still booked.
        $retry = in_array($result->status, [ManageChangeResult::SLOT_TAKEN, ManageChangeResult::PATIENT_BUSY], true);

        return redirect()
            ->route($retry ? 'booking.manage.change' : 'booking.manage.show', ['token' => $token])
            ->with('manage_notice', match ($result->status) {
                ManageChangeResult::CHANGED => 'changed',
                ManageChangeResult::UNCHANGED => 'unchanged',
                ManageChangeResult::SLOT_TAKEN => 'change_slot_taken',
                ManageChangeResult::PATIENT_BUSY => 'change_patient_busy',
                default => 'change_not_allowed',
            });
    }

    /**
     * Add to Google Calendar for a confirmed appointment.
     */
    public function calendar(Request $request, string $token): Response|JsonResponse|RedirectResponse
    {
        if (! BookingRateLimits::attemptManage(BookingRateLimits::ipHash($request->ip()))) {
            return $this->limited();
        }

        $view = $this->links->viewFor($token);

        if ($view->state === ManageLinkView::GONE) {
            return $this->gone();
        }

        $event = $this->links->calendarEventFor($view);

        if ($event === null) {
            return redirect()->route('booking.manage.show', ['token' => $token]);
        }

        return redirect()->away($event->googleUrl());
    }

    /**
     * The one-line answer to the last cancel, flashed by cancel().
     */
    private function notice(): ?string
    {
        $notice = session('manage_notice');

        return is_string($notice) ? $notice : null;
    }

    private function limited(): Response|JsonResponse
    {
        return $this->page(BookingScreen::ManageLimited, $this->bare->present(), 429);
    }

    private function gone(): Response|JsonResponse
    {
        return $this->page(BookingScreen::ManageGone, $this->bare->present(), 404);
    }

    /**
     * @param  array<string, mixed>  $props
     */
    private function page(BookingScreen $screen, array $props, int $status = 200): Response|JsonResponse
    {
        return BookingPageResponse::make($screen, $props, $status);
    }
}
