<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Appointments\DTO\UpdateAppointmentData;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Services\AppointmentService;
use App\Domains\Booking\DTO\ManageChangeResult;
use App\Domains\Booking\DTO\ManageLinkView;
use App\Domains\Booking\DTO\SlotQueryData;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Events\AppointmentChangedByPatient;
use App\Domains\Booking\Interface\IBookingRequestRepository;
use App\Domains\Booking\Interface\Services\IAvailabilityService;
use App\Domains\Booking\Repositories\BookingSettingsRepository;
use App\Domains\Booking\Repositories\LocationSettingsRepository;
use App\Domains\Booking\Services\BookingLockService;
use App\Domains\Booking\Services\BookingManageLinkService;
use App\Domains\Booking\Services\BookingOpenGate;
use App\Domains\Booking\Services\BookingPatientOverlap;
use App\Domains\Booking\Services\BookingPhoneStanding;
use App\Domains\Booking\Services\BookingPlatformPause;
use App\Domains\Booking\Services\BookingPortalService;
use App\Domains\Booking\Support\BookingRateLimits;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * "Change time" on the manage page (decision 10) and in the patient account. A returning patient moves
 * their own appointment before the cancel cutoff, under the same rules as a new booking, within the
 * therapist's change limit. The one appointment is moved, under the therapist lock, so the patient never
 * holds none or two, and a time that cannot be taken leaves the old one as it was. A blocked number cannot
 * change (it can still cancel). The manage link and the account share every rule below; the account also
 * checks, under the lock, that the viewer still sees the appointment's patient.
 */
final class ChangeAppointmentByPatientAction
{
    public function __construct(
        private readonly BookingLockService $lock,
        private readonly IBookingRequestRepository $requests,
        private readonly BookingManageLinkService $links,
        private readonly AppointmentService $appointments,
        private readonly IAvailabilityService $availability,
        private readonly LocationSettingsRepository $locations,
        private readonly BookingPatientOverlap $overlap,
        private readonly BookingPhoneStanding $standing,
        private readonly AuditLogService $audit,
        private readonly BookingSettingsRepository $settings,
        private readonly BookingPortalService $portal,
        private readonly BookingOpenGate $gate,
        private readonly BookingPlatformPause $pause,
    ) {}

    /** Whether the page offers it; execute() decides again under the lock. */
    public function allowed(ManageLinkView $view): bool
    {
        return $this->offered($view) && ! $this->usedUp($view);
    }

    /** It would be offered, but the patient has used their changes: "Please contact the clinic". */
    public function limitReached(ManageLinkView $view): bool
    {
        return $this->offered($view) && $this->usedUp($view);
    }

    private function usedUp(ManageLinkView $view): bool
    {
        $limit = (int) ($this->settings->findForTherapist((int) $view->request?->therapist_id)?->max_patient_changes ?? 2);

        return (int) $view->request?->patient_change_count >= $limit;
    }

    private function offered(ManageLinkView $view): bool
    {
        // A change is a new booking of a time: not while the platform has online booking paused.
        return ! $this->pause->isPaused()
            && $view->state === ManageLinkView::CONFIRMED
            && $view->canCancelAppointment
            && $view->appointment !== null
            && $view->request !== null
            && $view->request->patient_type === BookingPatientType::Returning
            && $view->appointment->location_type !== AppointmentLocationType::Private
            && ! $this->standing->refused((int) $view->request->therapist_id, (string) $view->request->phone_hash);
    }

    public function execute(string $token, int $locationId, string $date, string $time): ManageChangeResult
    {
        $view = $this->links->viewFor($token);

        if ($view->request === null) {
            return new ManageChangeResult(ManageChangeResult::GONE);
        }

        return $this->change((int) $view->request->id, (int) $view->request->therapist_id, $locationId, $date, $time);
    }

    /**
     * The patient account's "Change time". The viewer must see the appointment's patient (own file or an
     * active dependent); anything else answers GONE, like an unknown request.
     */
    public function executeForPortal(int $requestId, User $viewer, int $locationId, string $date, string $time): ManageChangeResult
    {
        $request = $this->requests->findById($requestId);
        $appointment = $request?->appointment_schedule_id !== null ? AppointmentSchedule::query()->find($request->appointment_schedule_id) : null;

        if ($request === null || $appointment === null || ! $this->portal->holdsAppointment($viewer, $appointment)) {
            return new ManageChangeResult(ManageChangeResult::GONE);
        }

        if ($this->gate->readOnly((int) $request->therapist_id)) {
            return new ManageChangeResult(ManageChangeResult::NOT_ALLOWED);
        }

        return $this->change($requestId, (int) $request->therapist_id, $locationId, $date, $time, $viewer);
    }

    /**
     * @param  User|null  $viewer  the account user, checked again on the locked rows; null for the manage link
     */
    private function change(int $requestId, int $therapistId, int $locationId, string $date, string $time, ?User $viewer = null): ManageChangeResult
    {
        return DB::transaction(function () use ($requestId, $therapistId, $locationId, $date, $time, $viewer): ManageChangeResult {
            $this->lock->acquireForTherapist($therapistId);

            $request = $this->requests->findForUpdate($requestId);
            $appointment = $request?->appointment_schedule_id !== null
                ? AppointmentSchedule::query()->lockForUpdate()->find($request->appointment_schedule_id)
                : null;

            if ($viewer !== null && ($appointment === null || ! $this->portal->holdsAppointment($viewer, $appointment))) {
                return new ManageChangeResult(ManageChangeResult::GONE);
            }

            $view = $request !== null ? $this->links->viewForRequest($request, viewerHoldsAppointment: $viewer !== null) : null;

            if ($view === null || $appointment === null || ! $this->offered($view)) {
                return new ManageChangeResult(ManageChangeResult::NOT_ALLOWED);
            }

            $oldDate = $appointment->date->toDateString();
            $oldTime = substr((string) $appointment->time, 0, 5);
            $oldLocationId = (int) $appointment->therapist_location_id;

            if ($oldDate === $date && $oldTime === $time && $oldLocationId === $locationId) {
                return new ManageChangeResult(ManageChangeResult::UNCHANGED);
            }

            if ($this->usedUp($view)) {
                return new ManageChangeResult(ManageChangeResult::NOT_ALLOWED);
            }

            $query = new SlotQueryData($therapistId, $locationId, $date, BookingPatientType::Returning, excludeAppointmentId: (int) $appointment->id);

            if (! $this->availability->isSlotAvailable($query, $time)) {
                return new ManageChangeResult(ManageChangeResult::SLOT_TAKEN);
            }

            $duration = $this->availability->slotsForDate($query)[0]->durationMin;

            if ($appointment->patient_id !== null
                && $this->overlap->has($therapistId, (int) $appointment->patient_id, $date, $time, $duration, (int) $appointment->id)) {
                return new ManageChangeResult(ManageChangeResult::PATIENT_BUSY);
            }

            $this->appointments->update(new UpdateAppointmentData(
                (int) $appointment->id,
                $date,
                $time,
                $duration,
                $appointment->type,
                $appointment->injury_id !== null ? (int) $appointment->injury_id : null,
                $appointment->notes,
                $appointment->location_type,
                $locationId,
            ), $therapistId, byPatient: true);

            $this->audit->log(
                action: 'appointment.changed_by_patient',
                target: $appointment,
                oldValues: ['date' => $oldDate, 'start_time' => $oldTime, 'therapist_location_id' => $oldLocationId],
                newValues: ['date' => $date, 'start_time' => $time, 'therapist_location_id' => $locationId, 'booking_request_id' => (int) $request->id],
                actorType: AuditActorType::Patient,
                withoutActor: true,
                hashClientIp: BookingRateLimits::auditIpHash(...),
            );

            $request->forceFill(['patient_change_count' => (int) $request->patient_change_count + 1])->save();

            $appointmentId = (int) $appointment->id;
            DB::afterCommit(fn () => AppointmentChangedByPatient::dispatch($requestId, $appointmentId, $therapistId));

            return new ManageChangeResult(ManageChangeResult::CHANGED);
        });
    }
}
