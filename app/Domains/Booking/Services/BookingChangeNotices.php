<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Services\AppointmentClock;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Jobs\SendBookingChangeNoticeJob;
use App\Domains\Booking\Jobs\SendBookingTherapistChangeMailJob;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Support\BookingKnownState;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Who still has to hear that a booked appointment changed or was cancelled.
 *
 * A change waits `booking.notice_delay_minutes` and only the final state goes out: each change gets a new
 * token and only the job holding the latest one acts; a state equal to what the person already knows
 * sends nothing. Within `booking.notice_urgent_hours` of the appointment it goes at once. A new patient
 * gets a WhatsApp; a returning patient gets nothing from the system, the therapist is shown "Patient not
 * told" until they message the patient themselves.
 */
final class BookingChangeNotices
{
    public function __construct(private readonly AppointmentClock $clock) {}

    /** The therapist moved, cancelled, restored or deleted it. */
    public function changedByTherapist(int $appointmentId, bool $deleting = false): void
    {
        $request = BookingRequest::query()->where('appointment_schedule_id', $appointmentId)->first();

        if ($request === null) {
            return;
        }

        $current = $deleting ? BookingKnownState::CANCELLED : BookingKnownState::of(AppointmentSchedule::query()->find($appointmentId));

        if ($current === null) {
            return;
        }

        // The therapist did it, so they know: a patient change still waiting to be emailed is moot.
        $request->forceFill(['therapist_known_state' => $current, 'therapist_notice_token' => null]);
        $news = $current !== $request->patient_known_state && $this->upcoming($request, $current, $request->patient_known_state);
        $token = $news ? (string) Str::uuid() : null;
        $request->forceFill(['patient_notice_token' => $token])->save();

        // With the new templates off nothing can be sent, and the returning patient is messaged by hand.
        if ($token === null || $request->patient_type === BookingPatientType::Returning || ! BookingPatientMessages::enabled()) {
            return;
        }

        SendBookingChangeNoticeJob::dispatch((int) $request->id, $token)
            ->delay($this->sendAt($request, $current, $request->patient_known_state))
            ->afterCommit();
    }

    /** The patient changed or cancelled it themselves: they know, and the therapist gets the grouped email. */
    public function changedByPatient(int $requestId, string $locale): void
    {
        $request = BookingRequest::query()->find($requestId);

        if ($request === null || $request->appointment_schedule_id === null) {
            return;
        }

        $current = BookingKnownState::of(AppointmentSchedule::query()->find($request->appointment_schedule_id));

        if ($current === null) {
            return;
        }

        $request->forceFill(['patient_known_state' => $current, 'patient_notice_token' => null]);
        $news = $current !== $request->therapist_known_state;
        $token = $news ? (string) Str::uuid() : null;
        $request->forceFill(['therapist_notice_token' => $token])->save();

        if ($token !== null) {
            SendBookingTherapistChangeMailJob::dispatch($requestId, $token, $locale)
                ->delay($this->sendAt($request, $current, $request->therapist_known_state))
                ->afterCommit();
        }
    }

    /** At once when the old or the new time is close, else after the waiting minutes. */
    private function sendAt(BookingRequest $request, ?string $current, ?string $known): CarbonImmutable
    {
        $now = CarbonImmutable::now();
        $urgent = $now->addHours((int) config('booking.notice_urgent_hours', 2));

        foreach ($this->starts($request, $current, $known) as $start) {
            if ($start->gt($now) && $start->lte($urgent)) {
                return $now;
            }
        }

        return $now->addMinutes((int) config('booking.notice_delay_minutes', 5));
    }

    /** Whether either time is still ahead: a change to the past is record keeping, not news. */
    public function upcoming(BookingRequest $request, ?string $current, ?string $known): bool
    {
        foreach ($this->starts($request, $current, $known) as $start) {
            if ($start->isFuture()) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<CarbonImmutable>
     */
    private function starts(BookingRequest $request, ?string $current, ?string $known): array
    {
        $zone = $this->clock->practiceZone((int) $request->therapist_id);
        $slots = array_filter([BookingKnownState::slot($current), BookingKnownState::slot($known)]);

        // A booking from before the state was kept, now cancelled: the time asked for is the one known.
        if ($slots === []) {
            $slots = [['date' => $request->date->toDateString(), 'time' => substr((string) $request->start_time, 0, 5)]];
        }

        return array_values(array_map(fn (array $s): CarbonImmutable => $this->clock->localToInstant($s['date'], $s['time'], $zone), $slots));
    }
}
