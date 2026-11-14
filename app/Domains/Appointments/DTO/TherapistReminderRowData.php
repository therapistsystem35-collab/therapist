<?php

declare(strict_types=1);

namespace App\Domains\Appointments\DTO;

use App\Domains\Appointments\Enums\TherapistReminderLabel;

/**
 * One appointment's reminder on the therapist Reminders page. An explicit allow-list of display
 * text only: no raw ids, and never the message text, a phone number (plain, masked or hashed),
 * Meta ids or errors, the template, pricing or raw payloads. Times are already formatted in the
 * therapist's practice zone. $hint is the line under the badge for this tab, or null.
 *
 * $rowKey is an opaque HMAC of the row (stable across renders, so Livewire keeps each row's open
 * state), never an id. $patientUrl is the patient's profile, carrying a freshly encrypted id; it
 * is set only when the patient is still the therapist's own and not removed, and the profile page
 * checks ownership again, so the link grants nothing.
 */
final readonly class TherapistReminderRowData
{
    /**
     * @param  list<TherapistReminderStepData>  $steps  the four tracker steps, in order
     * @param  int  $progress  how many of the four steps are reached (1..4)
     * @param  string|null  $latestEventLabel  the last reached step with its time, e.g. "Delivered · Nov 11, 2:18 PM"
     * @param  string|null  $dayKey  Upcoming only: the appointment day (Y-m-d) the row is grouped under
     * @param  string|null  $dayLabel  Upcoming only: that day's heading, e.g. "Tomorrow · Fri, Nov 13"
     * @param  string|null  $sendsAtLabel  Upcoming Scheduled only: when the reminder goes out
     */
    public function __construct(
        public string $rowKey,
        public string $patientName,
        public ?string $patientUrl,
        public string $appointmentLabel,
        public string $appointmentTimeLabel,
        public string $locationLabel,
        public TherapistReminderLabel $label,
        public ?string $hint,
        public array $steps,
        public int $progress,
        public ?string $latestEventLabel,
        public ?string $dayKey = null,
        public ?string $dayLabel = null,
        public ?string $sendsAtLabel = null,
    ) {}
}
