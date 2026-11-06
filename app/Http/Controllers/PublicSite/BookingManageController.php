<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicSite;

use App\Domains\Booking\Actions\CancelAppointmentByPatientAction;
use App\Domains\Booking\Actions\CancelBookingRequestByPatientAction;
use App\Domains\Booking\DTO\ManageCancelResult;
use App\Domains\Booking\DTO\ManageLinkView;
use App\Domains\Booking\Enums\BookingScreen;
use App\Domains\Booking\Presentation\Screens\BareScreen;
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
    ) {}

    public function show(Request $request, string $token): Response|JsonResponse
    {
        if (! BookingRateLimits::attemptManage(BookingRateLimits::ipHash($request->ip()))) {
            return $this->limited();
        }

        $view = $this->links->viewFor($token);

        if ($view->state === ManageLinkView::GONE) {
            return $this->gone();
        }

        return $this->page(BookingScreen::Manage, $this->manage->present($view, $token, $this->notice()));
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
