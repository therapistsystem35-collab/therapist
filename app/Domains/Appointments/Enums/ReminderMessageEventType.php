<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Enums;

/**
 * One step on the timeline of a WhatsApp reminder.
 */
enum ReminderMessageEventType: string
{
    case Queued = 'queued';
    case Deferred = 'deferred';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case NotSent = 'not_sent';
    case Sent = 'sent';
    case Delivered = 'delivered';
    case Read = 'read';
    case Failed = 'failed';
    case ButtonReply = 'button_reply';

    public function label(): string
    {
        return match ($this) {
            self::Queued => 'Queued',
            self::Deferred => 'Delayed',
            self::Accepted => 'Accepted by Meta',
            self::Rejected => 'Rejected by Meta',
            self::NotSent => 'Not sent',
            self::Sent => 'Sent',
            self::Delivered => 'Delivered',
            self::Read => 'Read',
            self::Failed => 'Failed',
            self::ButtonReply => 'Patient tapped a button',
        };
    }

    /** The Meta webhook status this event records, or null for one of ours. */
    public static function fromMetaStatus(string $status): ?self
    {
        return match (strtolower($status)) {
            'sent' => self::Sent,
            'delivered' => self::Delivered,
            'read' => self::Read,
            'failed' => self::Failed,
            default => null,
        };
    }
}
