<?php

declare(strict_types=1);

namespace App\Domains\Booking\Presentation;

use App\Domains\Booking\DTO\CreateBookingRequestResult as R;
use App\Domains\Booking\DTO\ManageCancelResult;
use App\Domains\Booking\DTO\ManageChangeResult;
use App\Domains\Booking\DTO\ManageLinkView;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Support\BookingPatientDate;
use App\Domains\Booking\Support\BookingShareLink;
use App\Domains\Therapists\Models\TherapistLocation;
use Carbon\CarbonImmutable;

/**
 * The patient portal "Book appointment" copy (booking_portal lang): page labels, the booking outcome,
 * the cancel toast and the status of a row in "Your bookings".
 */
final class BookingPortalCopy
{
    /**
     * @return array{status: string, message: string, clearTime: bool, clearConsent: bool}
     */
    public static function outcome(R $result): array
    {
        $outcome = match ($result->status) {
            R::CONFIRMED => ['status' => 'ok', 'message' => __('booking_portal.outcome.confirmed')],
            R::PENDING => ['status' => 'ok', 'message' => __('booking_portal.outcome.pending')],
            R::REPLAYED => ['status' => 'ok', 'message' => __('booking_portal.outcome.replayed')],
            R::SLOT_UNAVAILABLE => ['status' => 'warn', 'message' => __('booking_portal.outcome.slot_unavailable')],
            R::BLOCKED => ['status' => 'error', 'message' => __('booking_portal.outcome.blocked')],
            R::PATIENT_BUSY => ['status' => 'warn', 'message' => __('booking_portal.outcome.patient_busy')],
            R::PENDING_LIMIT => ['status' => 'warn', 'message' => __('booking_portal.outcome.pending_limit')],
            R::UPCOMING_LIMIT => ['status' => 'warn', 'message' => __('booking_portal.outcome.upcoming_limit')],
            R::RATE_LIMITED => ['status' => 'warn', 'message' => __('booking_portal.outcome.rate_limited')],
            R::INVALID_INPUT => ['status' => 'error', 'message' => (string) collect($result->errors)->flatten()->first() ?: __('booking_portal.outcome.invalid')],
            default => ['status' => 'error', 'message' => __('booking_portal.outcome.closed')],
        };

        return [
            'status' => (string) $outcome['status'],
            'message' => (string) $outcome['message'],
            'clearTime' => $result->created() || $result->status === R::REPLAYED || $result->status === R::SLOT_UNAVAILABLE,
            'clearConsent' => $result->created() || $result->status === R::REPLAYED,
        ];
    }

    /**
     * What the success popup shows for a booking that was just confirmed, with its private link.
     *
     * @return array{when: string, location: string, url: string, whatsAppUrl: string}|null
     */
    public static function saved(R $result): ?array
    {
        $request = $result->request;

        if ($request === null || $result->plainToken === null || $request->status !== BookingRequestStatus::Accepted) {
            return null;
        }

        $date = CarbonImmutable::parse($request->date->toDateString());
        $time = substr((string) $request->start_time, 0, 5);
        $location = (string) TherapistLocation::withTrashed()->find($request->therapist_location_id)?->name;
        $url = route('booking.manage.show', ['token' => $result->plainToken]);

        return [
            'when' => BookingPatientDate::shortDay($date).' '.$date->format('Y').', '.BookingPatientDate::time($time),
            'location' => $location,
            'url' => $url,
            'whatsAppUrl' => BookingShareLink::save($date, $time, $location, $url),
        ];
    }

    /**
     * @return array{title: string, status: string}
     */
    public static function cancelToast(?ManageCancelResult $result): array
    {
        return match (true) {
            $result?->cancelledBy === ManageCancelResult::BY_CLINIC => ['title' => __('booking.manage.notice_clinic_cancelled'), 'status' => 'warning'],
            $result?->cancelled() === true => ['title' => __('booking_portal.cancelled'), 'status' => 'success'],
            $result?->status === ManageCancelResult::EXPIRED => ['title' => __('booking.manage.lead_expired'), 'status' => 'warning'],
            default => ['title' => __('booking_portal.cannot_cancel'), 'status' => 'warning'],
        };
    }

    /**
     * The account's "Change time" answer, in the manage link's words. `retry`: the old time is kept and the
     * patient should pick another one.
     *
     * @return array{title: string, status: string, retry: bool}
     */
    public static function changeToast(ManageChangeResult $result): array
    {
        return match ($result->status) {
            ManageChangeResult::CHANGED => ['title' => __('booking.manage.notice_changed'), 'status' => 'success', 'retry' => false],
            ManageChangeResult::UNCHANGED => ['title' => __('booking.manage.notice_unchanged'), 'status' => 'success', 'retry' => false],
            ManageChangeResult::SLOT_TAKEN => ['title' => __('booking.manage.notice_change_slot_taken'), 'status' => 'warning', 'retry' => true],
            ManageChangeResult::PATIENT_BUSY => ['title' => __('booking.manage.notice_change_patient_busy'), 'status' => 'warning', 'retry' => true],
            default => ['title' => __('booking.manage.notice_change_not_allowed'), 'status' => 'warning', 'retry' => false],
        };
    }

    public static function statusText(string $state): string
    {
        return match ($state) {
            ManageLinkView::PENDING => __('booking_portal.status.pending'),
            ManageLinkView::CONFIRMED => __('booking_portal.status.confirmed'),
            ManageLinkView::TIME_PROPOSED => __('booking_portal.status.time_proposed'),
            ManageLinkView::DECLINED => __('booking_portal.status.declined'),
            ManageLinkView::PASSED => __('booking_portal.status.passed'),
            ManageLinkView::REJECTED, ManageLinkView::EXPIRED => __('booking_portal.status.not_confirmed'),
            ManageLinkView::VOIDED => __('booking_portal.status.voided'),
            ManageLinkView::CANCELLED_BY_PATIENT => __('booking_portal.status.cancelled_by_patient'),
            ManageLinkView::APPOINTMENT_CANCELLED => __('booking_portal.status.appointment_cancelled'),
            ManageLinkView::CLINIC_CANCELLED => __('booking.manage.status_clinic_cancelled'),
            ManageLinkView::COMPLETED => __('booking.manage.status_completed'),
            ManageLinkView::REASSIGNED => __('booking.manage.lead_reassigned'),
            default => __('booking_portal.status.closed'),
        };
    }

    /**
     * @param  bool  $paused  the platform paused online booking: the empty state says it is back soon
     * @return array<string, string>
     */
    public static function labels(bool $paused = false): array
    {
        return [
            'title' => __('booking_portal.title'),
            'home' => __('booking_portal.breadcrumb_home'),
            'back' => __('booking_portal.back'),
            'noneTitle' => __($paused ? 'booking_portal.paused_title' : 'booking_portal.none_title'),
            'noneLead' => __($paused ? 'booking_portal.paused_lead' : 'booking_portal.none_lead'),
            'heading' => __('booking_portal.heading'),
            'therapist' => __('booking_portal.therapist'),
            'with' => __('booking_portal.with'),
            'who' => __('booking_portal.who'),
            'fileNumber' => __('booking_portal.file_number'),
            'location' => __('booking_portal.location'),
            'at' => __('booking_portal.at'),
            'day' => __('booking_portal.day'),
            'noDays' => __('booking_portal.no_days'),
            'pickDay' => __('booking_portal.pick_day'),
            'lengthZone' => __('booking_portal.length_zone'),
            'consent' => __('booking_portal.consent'),
            'confirm' => __('booking_portal.confirm'),
            'bookingsTitle' => __('booking_portal.bookings_title'),
            'forName' => __('booking_portal.for'),
            'startsSoon' => __('booking_portal.starts_soon'),
            'cancelRequest' => __('booking_portal.cancel_request'),
            'cancelRequestConfirm' => __('booking_portal.cancel_request_confirm'),
            'cancelAppointment' => __('booking_portal.cancel_appointment'),
            'cancelAppointmentConfirm' => __('booking_portal.cancel_appointment_confirm'),
            'savedTitle' => __('booking_portal.saved_title'),
            'savedLink' => __('booking.done.save_link'),
            'savedCopy' => __('booking.done.copy_link'),
            'savedCopied' => __('booking.done.copied'),
            'savedWhatsApp' => __('booking.done.save_whatsapp'),
            'savedDone' => __('booking.done.popup_close'),
        ];
    }
}
