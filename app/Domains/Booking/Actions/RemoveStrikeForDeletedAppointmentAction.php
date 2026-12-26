<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Interface\IStrikeRepository;
use App\Domains\Booking\Models\BookingRequest;

/**
 * A hard deleted appointment takes its no-show strike with it (booking_strikes cascades on
 * appointment_schedule_id). Runs from AppointmentDeleting, inside the delete transaction and before the
 * row goes, so the strike is removed and audited as `booking_strike.removed` with the actor who deleted
 * it (spec 21). If the delete rolls back, so do the removal and the audit.
 *
 * No therapist booking lock here: the delete already holds the appointment row lock, and taking the
 * advisory lock after it would invert the order the booking paths use (advisory lock, then the row) and
 * risk a deadlock. The strike row itself is locked instead, and nothing about a request is decided.
 */
final class RemoveStrikeForDeletedAppointmentAction
{
    public function __construct(
        private readonly IStrikeRepository $strikes,
        private readonly AuditLogService $audit,
    ) {}

    /**
     * @param  AuditActorType  $actorType  Therapist with their id when they deleted it, System otherwise
     */
    public function execute(int $appointmentId, AuditActorType $actorType = AuditActorType::System, ?int $actorId = null): void
    {
        $strike = $this->strikes->findForAppointmentForUpdate($appointmentId);

        if ($strike === null) {
            return;
        }

        $request = BookingRequest::query()->where('appointment_schedule_id', $appointmentId)->first();
        $date = AppointmentSchedule::query()->whereKey($appointmentId)->value('date');
        $actorId = $actorType === AuditActorType::Therapist ? $actorId : null;

        $this->strikes->remove($strike);

        // No phone, hash or name in the payload (spec 21.3). The entity is the request the strike came
        // from, like the other strike events: the appointment row is about to go, so it only keeps its id and date.
        $this->audit->log(
            action: AuditAction::BookingStrikeRemoved,
            actorId: $actorId,
            newValues: [
                'appointment_schedule_id' => $appointmentId,
                'date' => $date !== null ? substr((string) $date, 0, 10) : null,
                'reason' => 'appointment_deleted',
            ],
            entityType: $request !== null ? 'booking_request' : 'booking_strike',
            entityId: $request !== null ? (int) $request->id : (int) $strike->id,
            actorType: $actorType,
            withoutActor: $actorId === null,
        );
    }
}
