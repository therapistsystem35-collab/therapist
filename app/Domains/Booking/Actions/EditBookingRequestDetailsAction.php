<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Appointments\Support\CalendarRealtime;
use App\Domains\Booking\DTO\EditBookingRequestDetailsData;
use App\Domains\Booking\DTO\EditBookingRequestDetailsResult as R;
use App\Domains\Booking\DTO\SlotQueryData;
use App\Domains\Booking\Enums\BookingForWhom;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Interface\IBookingRequestRepository;
use App\Domains\Booking\Interface\Services\IAvailabilityService;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Services\BookingLockService;
use App\Domains\Booking\Services\BookingPatientOverlap;
use App\Domains\Booking\Services\BookingPatientResolver;
use App\Domains\Booking\Services\BookingRequestExpiry;
use App\Domains\Booking\Support\BookingPatientName;
use App\Domains\Booking\Support\ResolvesBookingTherapist;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * The therapist corrects an open request: for a new patient the patient name, relationship and guardian
 * name; while it is pending also the day and time. Only the request changes, never a user, patient or
 * guardian record, and nothing is sent. The phone is the one the request was made with and is not editable.
 * While a proposed time waits for the patient, the relationship and the time are not changed from here.
 */
final class EditBookingRequestDetailsAction
{
    use ResolvesBookingTherapist;

    public function __construct(
        private readonly BookingLockService $lock,
        private readonly IBookingRequestRepository $requests,
        private readonly BookingPatientResolver $patients,
        private readonly IAvailabilityService $availability,
        private readonly BookingPatientOverlap $overlap,
        private readonly WithdrawTimeProposalAction $withdraw,
        private readonly BookingRequestExpiry $expiry,
        private readonly AuditLogService $audit,
    ) {}

    public function execute(EditBookingRequestDetailsData $data): R
    {
        $therapist = $this->therapist();
        $therapistId = (int) $therapist->id;

        $result = DB::transaction(function () use ($data, $therapist, $therapistId): R {
            $this->lock->acquireForTherapist($therapistId);

            $request = $this->requests->findForUpdate($data->requestId);

            // Another therapist's request looks the same as a missing one.
            if ($request === null || (int) $request->therapist_id !== $therapistId) {
                return R::refused(__('booking.sheet.error_handled'));
            }

            Gate::forUser($therapist)->authorize('decide', $request);

            if (! in_array($request->status, [BookingRequestStatus::Pending, BookingRequestStatus::TimeProposed], true)) {
                return R::refused(__('booking.sheet.error_handled'));
            }

            $now = CarbonImmutable::now();

            if ($this->expiry->expireIfDue($request, $now)) {
                return R::refused(__('booking.sheet.error_expired'));
            }

            // A returning request's name is the patient record's, which is never edited from here.
            if ($request->patient_type === BookingPatientType::New && ($refusal = $this->fillNames($request, $data)) !== null) {
                return $refusal;
            }

            $previous = [
                'date' => $request->date->toDateString(),
                'start_time' => substr((string) $request->start_time, 0, 5),
            ];
            $date = $data->date ?? $previous['date'];
            $time = $data->time ?? $previous['start_time'];
            $moved = $date !== $previous['date'] || $time !== $previous['start_time'];

            if ($moved) {
                // The patient may hold a link to the proposed time: it changes by proposing again.
                if ($request->status !== BookingRequestStatus::Pending) {
                    return R::refused(__('booking.edit_details.error_waiting_time'), 'time');
                }

                if (! $this->isFree($request, $date, $time)) {
                    return R::refused(__('booking.proposal.error_slot'), 'time');
                }

                // Only what differs: the stored time has seconds and would always read as changed.
                $request->forceFill(array_diff_assoc(['date' => $date, 'start_time' => $time], $previous));
                // A fresh response window that never runs past the new time, and its own expiry reminder.
                $request->forceFill([
                    'original_slot_lost' => false,
                    'expires_at' => $this->withdraw->pendingExpiry($request, $therapistId, $now),
                    'nudged_at' => null,
                ]);
            }

            // Compared decrypted: the ciphertext differs on every write.
            $changed = array_values(array_filter(
                ['full_name', 'booking_for', 'booker_name', 'date', 'start_time'],
                fn (string $field): bool => $request->isDirty($field),
            ));

            if ($changed === []) {
                return R::saved();
            }

            $this->requests->save($request);

            // Which fields, never the names: they are encrypted on the request. The day and time are not.
            $this->audit->log(
                action: AuditAction::BookingRequestDetailsEdited,
                actorId: $therapistId,
                oldValues: $moved ? $previous : [],
                newValues: ['changed_fields' => $changed, ...($moved ? ['date' => $date, 'start_time' => $time] : [])],
                entityType: 'booking_request',
                entityId: (int) $request->id,
                actorType: AuditActorType::Therapist,
            );

            return R::saved($moved);
        });

        if ($result->ok()) {
            // The calendar's placeholder carries the patient name, day and time.
            CalendarRealtime::bump($therapistId);
        }

        return $result;
    }

    /** Fills the names onto a new patient request, or says which one is at fault. */
    private function fillNames(BookingRequest $request, EditBookingRequestDetailsData $data): ?R
    {
        $fullName = BookingPatientName::clean($data->fullName);

        if ($fullName === null) {
            return R::refused(__('booking.edit_details.error_name'), 'full_name');
        }

        $for = BookingForWhom::tryFrom($data->bookingFor);

        // A "someone else" request cannot become "me": that would put the booker's number on the patient.
        if ($for === null || ($for === BookingForWhom::Me && $request->isForSomeoneElse())) {
            return R::refused(__('booking.edit_details.error_relationship'), 'booking_for');
        }

        // Turning "me" into someone else would take the patient's confirm link away.
        if ($request->status === BookingRequestStatus::TimeProposed && $for !== ($request->booking_for ?? BookingForWhom::Me)) {
            return R::refused(__('booking.edit_details.error_relationship_waiting'), 'booking_for');
        }

        $request->fill(['full_name' => $fullName]);

        // "me" stays as stored (it may be null); only a move to someone else is a change.
        if ($for !== BookingForWhom::Me) {
            $request->fill(['booking_for' => $for]);
        }

        // With an account on the number, that account is the guardian and the typed name is not used.
        if ($for !== BookingForWhom::Me && ! $this->patients->options($request)->phoneHasOwner) {
            $guardianName = BookingPatientName::clean($data->guardianName);

            if ($guardianName === null) {
                return R::refused(__('booking.edit_details.error_guardian_name'), 'guardian_name');
            }

            $request->fill(['booker_name' => $guardianName]);
        }

        return null;
    }

    /** The check a proposed time gets: offered at this place and length, and the patient is not busy. */
    private function isFree(BookingRequest $request, string $date, string $time): bool
    {
        $therapistId = (int) $request->therapist_id;
        $slot = new SlotQueryData(
            $therapistId,
            (int) $request->therapist_location_id,
            $date,
            $request->patient_type,
            excludeBookingRequestId: (int) $request->id,
            durationMin: (int) $request->duration_min,
        );

        return $this->availability->isSlotAvailable($slot, $time)
            && ($request->patient_id === null || ! $this->overlap->has($therapistId, (int) $request->patient_id, $date, $time, (int) $request->duration_min));
    }
}
