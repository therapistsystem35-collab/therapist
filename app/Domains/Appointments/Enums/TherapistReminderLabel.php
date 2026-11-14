<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Enums;

/**
 * Where a reminder is, in the six words a therapist sees on their Reminders page. Mapped from the
 * stored ReminderMessageStatus by TherapistReminderStatusMapper; never stored.
 *
 * Not delivered is a real failure (WhatsApp reported the send failed). No confirmation yet is a
 * reminder that went out but whose delivery report has not come after the wait: usually the
 * patient's phone is offline, and WhatsApp still delivers it once the phone reconnects.
 */
enum TherapistReminderLabel: string
{
    case Scheduled = 'scheduled';
    case Sent = 'sent';
    case Delivered = 'delivered';
    case Read = 'read';
    case NotDelivered = 'not_delivered';
    case NoConfirmation = 'no_confirmation';

    public function label(): string
    {
        return match ($this) {
            self::Scheduled => 'Scheduled',
            self::Sent => 'Sent',
            self::Delivered => 'Delivered',
            self::Read => 'Read',
            self::NotDelivered => 'Not delivered',
            self::NoConfirmation => 'No confirmation yet',
        };
    }

    /** The shorter name on the status filter button. */
    public function filterLabel(): string
    {
        return $this === self::NoConfirmation ? 'No confirmation' : $this->label();
    }

    /** Colour family of the badge on the therapist page. */
    public function tone(): string
    {
        return match ($this) {
            self::Scheduled => 'neutral',
            self::Sent => 'blue',
            self::Delivered => 'teal',
            self::Read => 'green',
            self::NotDelivered => 'red',
            self::NoConfirmation => 'amber',
        };
    }

    /**
     * One short line under the badge, or null when there is nothing to say. Both problem labels
     * read differently by tab: before the appointment there is still time to reach the patient.
     */
    public function hint(bool $past): ?string
    {
        return match ($this) {
            self::NotDelivered => $past
                ? 'The patient did not receive this reminder.'
                : "Check the patient's number or call them.",
            self::NoConfirmation => $past
                ? "Sent, but the patient's phone never confirmed it. They may have been offline."
                : "Sent, but the patient's phone hasn't confirmed it yet. They may be offline. Consider calling them before the appointment.",
            default => null,
        };
    }
}
