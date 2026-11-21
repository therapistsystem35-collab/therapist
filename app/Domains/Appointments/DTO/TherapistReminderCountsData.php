<?php

declare(strict_types=1);

namespace App\Domains\Appointments\DTO;

use App\Domains\Appointments\Enums\TherapistReminderLabel;

/**
 * How many reminders carry each label, for the status filter on the therapist Reminders page.
 * Counted with the patient search applied and without the active status filter, so every filter
 * shows what choosing it would list. Upcoming fills only the two labels it filters by (Not
 * delivered and No confirmation yet); the rest stay 0 there.
 */
final readonly class TherapistReminderCountsData
{
    public function __construct(
        public int $all,
        public int $notDelivered,
        public int $sent,
        public int $delivered,
        public int $read,
        public int $noConfirmation = 0,
    ) {}

    /**
     * @param  array{all?: int, not_delivered?: int, no_confirmation?: int, sent?: int, delivered?: int, read?: int}  $counts
     */
    public static function fromArray(array $counts): self
    {
        return new self(
            all: (int) ($counts['all'] ?? 0),
            notDelivered: (int) ($counts['not_delivered'] ?? 0),
            sent: (int) ($counts['sent'] ?? 0),
            delivered: (int) ($counts['delivered'] ?? 0),
            read: (int) ($counts['read'] ?? 0),
            noConfirmation: (int) ($counts['no_confirmation'] ?? 0),
        );
    }

    /** The count for one label, or every reminder when $label is null. Scheduled is never Past. */
    public function count(?TherapistReminderLabel $label): int
    {
        return match ($label) {
            null => $this->all,
            TherapistReminderLabel::NotDelivered => $this->notDelivered,
            TherapistReminderLabel::NoConfirmation => $this->noConfirmation,
            TherapistReminderLabel::Sent => $this->sent,
            TherapistReminderLabel::Delivered => $this->delivered,
            TherapistReminderLabel::Read => $this->read,
            TherapistReminderLabel::Scheduled => 0,
        };
    }
}
