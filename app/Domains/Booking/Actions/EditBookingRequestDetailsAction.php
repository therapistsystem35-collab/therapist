<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Appointments\Support\CalendarRealtime;
use App\Domains\Booking\DTO\EditBookingRequestDetailsData;
use App\Domains\Booking\DTO\EditBookingRequestDetailsResult as R;
use App\Domains\Booking\Enums\BookingForWhom;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Interface\IBookingRequestRepository;
use App\Domains\Booking\Services\BookingLockService;
use App\Domains\Booking\Services\BookingPatientResolver;
use App\Domains\Booking\Services\BookingRequestExpiry;
use App\Domains\Booking\Support\BookingPatientName;
use App\Domains\Booking\Support\ResolvesBookingTherapist;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * The therapist corrects who a pending new patient request is for: patient name, relationship and
 * guardian name. Only the request changes, never a user, patient or guardian record, and nothing is
 * sent. The phone is the one the request was made with and is not editable.
 */
final class EditBookingRequestDetailsAction
{
    use ResolvesBookingTherapist;

    public function __construct(
        private readonly BookingLockService $lock,
        private readonly IBookingRequestRepository $requests,
        private readonly BookingPatientResolver $patients,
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

            if ($request->status !== BookingRequestStatus::Pending) {
                return R::refused(__('booking.sheet.error_handled'));
            }

            if ($this->expiry->expireIfDue($request, CarbonImmutable::now())) {
                return R::refused(__('booking.sheet.error_expired'));
            }

            // A returning request's name is the patient record's, which is never edited from here.
            if ($request->patient_type !== BookingPatientType::New) {
                return R::refused(__('booking.edit_details.error_not_editable'));
            }

            $fullName = BookingPatientName::clean($data->fullName);

            if ($fullName === null) {
                return R::refused(__('booking.edit_details.error_name'), 'full_name');
            }

            $for = BookingForWhom::tryFrom($data->bookingFor);

            // A "someone else" request cannot become "me": that would put the booker's number on the patient.
            if ($for === null || ($for === BookingForWhom::Me && $request->isForSomeoneElse())) {
                return R::refused(__('booking.edit_details.error_relationship'), 'booking_for');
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

            // Compared decrypted: the ciphertext differs on every write.
            $changed = array_values(array_filter(
                ['full_name', 'booking_for', 'booker_name'],
                fn (string $field): bool => $request->isDirty($field),
            ));

            if ($changed === []) {
                return R::saved();
            }

            $this->requests->save($request);

            // Which fields, never their values: the names are encrypted on the request.
            $this->audit->log(
                action: 'booking_request.details_edited',
                actorId: $therapistId,
                newValues: ['changed_fields' => $changed],
                entityType: 'booking_request',
                entityId: (int) $request->id,
                actorType: AuditActorType::Therapist,
            );

            return R::saved();
        });

        if ($result->ok()) {
            // The calendar's placeholder carries the patient name.
            CalendarRealtime::bump($therapistId);
        }

        return $result;
    }
}
