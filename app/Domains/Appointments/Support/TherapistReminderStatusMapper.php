<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Support;

use App\Domains\Appointments\Enums\ReminderMessageStatus;
use App\Domains\Appointments\Enums\TherapistReminderLabel;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Turns a stored reminder status into the label a therapist sees. Pure: the caller passes "now"
 * and the hours after which a sent reminder with no delivery report shows as No confirmation yet.
 *
 * Not delivered is only a real failure (status failed, failed_at set). A reminder still `sent`
 * after the wait is No confirmation yet: usually the patient's phone is offline, and WhatsApp
 * delivers it once the phone reconnects. That rule is display only: the stored row stays `sent`,
 * and a late delivered or read webhook moves it on to Delivered or Read as usual. The hours run
 * from the moment Meta accepted the send (accepted_at, then sent_at, then occurred_at).
 *
 * Rejected and not_sent have no label (null): no reminder reached WhatsApp, so the therapist page
 * leaves those rows out in its queries and never asks for their label.
 */
final class TherapistReminderStatusMapper
{
    public static function label(
        ReminderMessageStatus $status,
        ?CarbonInterface $acceptedAt,
        ?CarbonInterface $sentAt,
        CarbonInterface $occurredAt,
        CarbonInterface $now,
        int $noConfirmationAfterHours,
    ): ?TherapistReminderLabel {
        return match ($status) {
            ReminderMessageStatus::Queued, ReminderMessageStatus::Delayed => TherapistReminderLabel::Scheduled,
            ReminderMessageStatus::Sent => self::isPastDeliveryWait(self::sentAnchor($acceptedAt, $sentAt, $occurredAt), $now, $noConfirmationAfterHours)
                ? TherapistReminderLabel::NoConfirmation
                : TherapistReminderLabel::Sent,
            ReminderMessageStatus::Delivered => TherapistReminderLabel::Delivered,
            ReminderMessageStatus::Read => TherapistReminderLabel::Read,
            ReminderMessageStatus::Failed => TherapistReminderLabel::NotDelivered,
            ReminderMessageStatus::Rejected, ReminderMessageStatus::NotSent => null,
        };
    }

    /** When Meta took the send: the start of the delivery wait. */
    private static function sentAnchor(?CarbonInterface $acceptedAt, ?CarbonInterface $sentAt, CarbonInterface $occurredAt): CarbonInterface
    {
        return $acceptedAt ?? $sentAt ?? $occurredAt;
    }

    /** A sent reminder whose anchor is at or before this instant shows as No confirmation yet. */
    public static function noConfirmationCutoff(CarbonInterface $now, int $noConfirmationAfterHours): CarbonImmutable
    {
        return CarbonImmutable::instance($now)->subHours(max(0, $noConfirmationAfterHours));
    }

    private static function isPastDeliveryWait(CarbonInterface $anchor, CarbonInterface $now, int $noConfirmationAfterHours): bool
    {
        return $anchor->getTimestamp() <= self::noConfirmationCutoff($now, $noConfirmationAfterHours)->getTimestamp();
    }
}
