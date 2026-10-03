<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Interface\Services\IAppointmentClock;
use App\Domains\Appointments\Models\AppointmentSchedule;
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
 *   Online origin appointment, status Missed, and now is within 7 days after its end: strike exists.
 *   Missed more than 7 days after the end (edge 40): no strike, the status change itself is untouched.
 *   Any other status: the strike is removed (moving off Missed removes it).
 *   Manual appointments and strikes of other therapists never come into it.
 *
 * Runs from AppointmentStatusChanged, so the Appointments domain never imports Booking. Strikes and
 * blocks never affect manual booking by the therapist (spec 14.6): nothing in the manual path reads them.
 */
final class SyncStrikeForAppointmentAction
{
    public const int WINDOW_DAYS = 7;

    public function __construct(
        private readonly IStrikeRepository $strikes,
        private readonly IAppointmentClock $clock,
        private readonly AuditLogService $audit,
    ) {}

    public function execute(int $appointmentId): void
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

        DB::transaction(function () use ($appointment, $request): void {
            $existing = $this->strikes->findForAppointment((int) $appointment->id);
            $shouldHave = $appointment->status === AppointmentStatus::Missed && $this->withinWindow($appointment);

            if ($shouldHave && $existing === null) {
                $strike = $this->strikes->add((int) $request->therapist_id, (string) $request->phone_hash, (int) $appointment->id, CarbonImmutable::now());

                if ($strike->wasRecentlyCreated) {
                    $this->record('booking_strike.added', $request, $appointment);
                }

                return;
            }

            if (! $shouldHave && $existing !== null) {
                $this->strikes->remove($existing);
                $this->record('booking_strike.removed', $request, $appointment);
            }
        });
    }

    private function withinWindow(AppointmentSchedule $appointment): bool
    {
        $zone = $this->clock->practiceZone((int) $appointment->therapist_id);
        $end = $this->clock->endAt($appointment, $zone);

        return CarbonImmutable::now()->lte($end->addDays(self::WINDOW_DAYS));
    }

    private function record(string $action, BookingRequest $request, AppointmentSchedule $appointment): void
    {
        // No phone, hash or name in the payload (spec 21.3).
        $this->audit->log(
            action: $action,
            newValues: ['appointment_schedule_id' => (int) $appointment->id, 'date' => $appointment->date->toDateString()],
            entityType: 'booking_request',
            entityId: (int) $request->id,
            actorType: AuditActorType::System,
            withoutActor: true,
        );
    }
}
