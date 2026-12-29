<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Services\AppointmentClock;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Interface\IStrikeRepository;
use App\Domains\Booking\Models\BookingRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Keeps one appointment's strike in step with its status (spec 14.1 to 14.3, edges 22 and 40).
 *
 * A strike is a fact derived from the appointment, not a counter: one row per appointment, unique on
 * the appointment id. So calling this twice, or for every status change, is safe.
 *
 *   Online origin appointment, status Missed, and now is within `booking.strike_window_days` after its
 *   end: strike exists. Missed later than that (edge 40): no strike, the status change itself is untouched.
 *   Any other status: the strike is removed (moving off Missed removes it).
 *   Manual appointments and strikes of other therapists never come into it.
 *
 * The strike is keyed by the phone of whoever holds the appointment now: the requester's, or after the
 * clinic moved it to another patient, that patient's (SyncBookingHolderAction). It moves when they change.
 *
 * Runs from AppointmentStatusChanged and AppointmentPatientChanged, so the Appointments domain never
 * imports Booking. The audit names the real actor those events carry (spec 2 rule 7); a hard delete is
 * RemoveStrikeForDeletedAppointmentAction. Strikes and blocks never affect manual booking by the therapist
 * (spec 14.6): nothing in the manual path reads them.
 */
final class SyncStrikeForAppointmentAction
{
    public function __construct(
        private readonly IStrikeRepository $strikes,
        private readonly AppointmentClock $clock,
        private readonly AuditLogService $audit,
    ) {}

    /**
     * @param  AuditActorType  $actorType  who changed the appointment: Therapist with their id for a no-show
     *                                     they marked, System for the auto-close and other automatic changes
     */
    public function execute(int $appointmentId, AuditActorType $actorType = AuditActorType::System, ?int $actorId = null): void
    {
        $appointment = AppointmentSchedule::query()->find($appointmentId);

        if ($appointment === null || ! $appointment->source->isOnlineBooking()) {
            return;
        }

        $request = BookingRequest::query()
            ->where('appointment_schedule_id', $appointment->id)
            ->where('status', BookingRequestStatus::Accepted->value)
            ->first();

        if ($request === null) {
            return;
        }

        $actorId = $actorType === AuditActorType::Therapist ? $actorId : null;

        DB::transaction(function () use ($appointment, $request, $actorType, $actorId): void {
            $existing = $this->strikes->findForAppointment((int) $appointment->id);
            // Whoever holds the appointment now: the requester, or the patient the clinic moved it to. A
            // holder with no phone to key by gets no strike.
            $phoneHash = $request->holder_changed_at !== null ? $request->holder_phone_hash : $request->phone_hash;
            $shouldHave = $phoneHash !== null && $appointment->status === AppointmentStatus::Missed && $this->withinWindow($appointment);

            // The appointment moved to another phone since the strike was recorded: it moves with it.
            if ($existing !== null && $shouldHave && $existing->phone_hash !== $phoneHash) {
                $this->strikes->remove($existing);
                $this->record(AuditAction::BookingStrikeRemoved, $request, $appointment, $actorType, $actorId);
                $existing = null;
            }

            if ($shouldHave && $existing === null) {
                $strike = $this->strikes->add((int) $request->therapist_id, (string) $phoneHash, (int) $appointment->id, CarbonImmutable::now());

                if ($strike->wasRecentlyCreated) {
                    $this->record(AuditAction::BookingStrikeAdded, $request, $appointment, $actorType, $actorId);
                }

                return;
            }

            if (! $shouldHave && $existing !== null) {
                $this->strikes->remove($existing);
                $this->record(AuditAction::BookingStrikeRemoved, $request, $appointment, $actorType, $actorId);
            }
        });
    }

    private function withinWindow(AppointmentSchedule $appointment): bool
    {
        $zone = $this->clock->practiceZone((int) $appointment->therapist_id);
        $end = $this->clock->endAt($appointment, $zone);

        return CarbonImmutable::now()->lte($end->addDays(max(0, (int) config('booking.strike_window_days'))));
    }

    private function record(AuditAction $action, BookingRequest $request, AppointmentSchedule $appointment, AuditActorType $actorType, ?int $actorId): void
    {
        // No phone, hash or name in the payload (spec 21.3). The actor is whoever changed the appointment;
        // a therapist is named by id, the system and a patient by no one.
        $this->audit->log(
            action: $action,
            actorId: $actorId,
            newValues: ['appointment_schedule_id' => (int) $appointment->id, 'date' => $appointment->date->toDateString()],
            entityType: 'booking_request',
            entityId: (int) $request->id,
            actorType: $actorType,
            withoutActor: $actorId === null,
        );
    }
}
