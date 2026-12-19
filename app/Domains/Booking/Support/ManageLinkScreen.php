<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

use App\Domains\Booking\DTO\ManageLinkView;

/**
 * What the private manage page offers for each state (spec 13.4, 13.5), worked out once so the page only
 * draws it. Every state shows its words and the clinic's Call and WhatsApp buttons; the rest depends on
 * the state:
 *
 *   pending                 details, keep the link, Cancel request
 *   time_proposed           the new and the old time, keep the link, Confirm and Decline
 *   declined,
 *   proposal_expired        details, Book another time
 *   confirmed               details, keep the link, Add to calendar, Cancel appointment (or, inside the
 *                           cutoff, "Please contact the clinic")
 *   completed               details, Book another time
 *   passed                  details, Book another time
 *   rejected, expired       details, Book another time
 *   cancelled_by_patient    details, Book another time (the request)
 *   appointment_cancelled   details, Book another time (the appointment, cancelled by the patient)
 *   clinic_cancelled        details, the clinic phone only
 *   voided                  details, the clinic phone only (online booking is off for this clinic)
 *   reassigned              nothing but the clinic phone: the booking is someone else's now (spec 13.7)
 *   closed                  nothing but the clinic phone: the appointment no longer exists (edge 39)
 *
 * Add to calendar is for a confirmed appointment only, never for a cancelled, passed or completed one.
 */
final readonly class ManageLinkScreen
{
    private const array BOOK_AGAIN = [
        ManageLinkView::REJECTED,
        ManageLinkView::EXPIRED,
        ManageLinkView::DECLINED,
        ManageLinkView::PROPOSAL_EXPIRED,
        ManageLinkView::CANCELLED_BY_PATIENT,
        ManageLinkView::APPOINTMENT_CANCELLED,
        ManageLinkView::PASSED,
        ManageLinkView::COMPLETED,
    ];

    private const array NO_DETAILS = [
        ManageLinkView::REASSIGNED,
        ManageLinkView::CLOSED,
    ];

    public function __construct(
        /** The status box: wait (amber), ok (green), no (red) or off (grey). */
        public string $tone,
        /** The summary card with day, time, length and place. */
        public bool $showDetails,
        /** Copy link and Share: only while there is something to come back to. */
        public bool $keepLink,
        public bool $cancelRequest,
        public bool $cancelAppointment,
        /** Confirmed, but too close to cancel here: "Please contact the clinic". */
        public bool $insideCutoff,
        public bool $bookAgain,
        public bool $addToCalendar,
        /** Confirm and Decline for a proposed time. */
        public bool $answerProposal = false,
    ) {}

    public static function for(ManageLinkView $view): self
    {
        $state = $view->state;
        $confirmed = $state === ManageLinkView::CONFIRMED;

        return new self(
            tone: match ($state) {
                ManageLinkView::PENDING, ManageLinkView::TIME_PROPOSED => 'wait',
                ManageLinkView::CONFIRMED, ManageLinkView::COMPLETED => 'ok',
                ManageLinkView::REJECTED, ManageLinkView::EXPIRED, ManageLinkView::PROPOSAL_EXPIRED, ManageLinkView::VOIDED, ManageLinkView::CLINIC_CANCELLED => 'no',
                default => 'off',
            },
            showDetails: $view->date !== null && ! in_array($state, self::NO_DETAILS, true),
            keepLink: in_array($state, [ManageLinkView::PENDING, ManageLinkView::TIME_PROPOSED], true) || $confirmed,
            cancelRequest: $state === ManageLinkView::PENDING && $view->canCancelRequest,
            cancelAppointment: $confirmed && $view->canCancelAppointment,
            insideCutoff: $confirmed && ! $view->canCancelAppointment && $view->insideCutoff,
            bookAgain: in_array($state, self::BOOK_AGAIN, true),
            addToCalendar: $confirmed && $view->appointment !== null,
            answerProposal: $state === ManageLinkView::TIME_PROPOSED,
        );
    }
}
