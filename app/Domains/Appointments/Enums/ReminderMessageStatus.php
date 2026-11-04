<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Enums;

/**
 * Where a WhatsApp reminder is, derived from its first-seen timestamps (ReminderMessageStatusResolver),
 * never from the last event that arrived.
 *
 * Queued and Delayed: not handed to Meta yet. Rejected: Meta refused the send. Not sent: the job
 * stopped before Meta saw it (opted out, past the start, switched off). Sent onwards: Meta accepted it.
 * Failed: Meta accepted it, then reported it undeliverable.
 */
enum ReminderMessageStatus: string
{
    case Queued = 'queued';
    case Delayed = 'delayed';
    case Rejected = 'rejected';
    case NotSent = 'not_sent';
    case Sent = 'sent';
    case Delivered = 'delivered';
    case Read = 'read';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Queued => 'Queued',
            self::Delayed => 'Delayed',
            self::Rejected => 'Rejected by Meta',
            self::NotSent => 'Not sent',
            self::Sent => 'Sent',
            self::Delivered => 'Delivered',
            self::Read => 'Read',
            self::Failed => 'Failed',
        };
    }

    /** Colour family of the status badge on the admin page. */
    public function tone(): string
    {
        return match ($this) {
            self::Queued, self::Delayed => 'amber',
            self::Sent => 'blue',
            self::Delivered => 'teal',
            self::Read => 'green',
            self::Rejected, self::Failed => 'red',
            self::NotSent => 'muted',
        };
    }

    public function isProblem(): bool
    {
        return $this === self::Rejected || $this === self::Failed;
    }

    /** How far along Sent, Delivered, Read the message got: 0 to 3. */
    public function progressStep(): int
    {
        return match ($this) {
            self::Sent => 1,
            self::Delivered => 2,
            self::Read => 3,
            default => 0,
        };
    }
}
