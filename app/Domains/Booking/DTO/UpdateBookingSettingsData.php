<?php

declare(strict_types=1);

namespace App\Domains\Booking\DTO;

/**
 * The settings the Booking tab shows. The daily limit, the no-show limit, the response window and the
 * start time spacing are not on the tab: their columns keep the saved values (defaults: no daily
 * limit, 2, 24 hours, Automatic), and a save never touches them.
 *
 * `maxUpcomingBookings` is the "Upcoming bookings per patient" field. It is stored in the existing
 * `max_upcoming_per_phone` column (default 2), so every therapist already has a value.
 */
final readonly class UpdateBookingSettingsData
{
    public function __construct(
        public bool $enabled,
        public int $newDurationMin,
        public int $returningDurationMin,
        public int $bufferMin,
        public int $minNoticeHours,
        public int $horizonDays,
        public int $cancelCutoffHours,
        public int $maxUpcomingBookings,
        public bool $notifyEmail = true,
        /** Null leaves the stored limit as it is. */
        public ?int $maxPatientChanges = null,
    ) {}

    /**
     * Column => value, in the shape the repository and the audit diff use.
     *
     * @return array<string, mixed>
     */
    public function toAttributes(): array
    {
        return [
            'enabled' => $this->enabled,
            'new_duration_min' => $this->newDurationMin,
            'returning_duration_min' => $this->returningDurationMin,
            'buffer_min' => $this->bufferMin,
            'min_notice_hours' => $this->minNoticeHours,
            'horizon_days' => $this->horizonDays,
            'cancel_cutoff_hours' => $this->cancelCutoffHours,
            'max_upcoming_per_phone' => $this->maxUpcomingBookings,
            'notify_email' => $this->notifyEmail,
            ...($this->maxPatientChanges !== null ? ['max_patient_changes' => $this->maxPatientChanges] : []),
        ];
    }
}
