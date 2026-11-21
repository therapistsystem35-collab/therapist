<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Support;

use App\Domains\Appointments\Enums\ReminderMessageStatus;
use App\Domains\Appointments\Models\AppointmentReminderMessage;
use Carbon\CarbonInterface;

/**
 * The status of a reminder from the timestamps it has collected, so the order in which events
 * arrived never matters: a late "delivered" cannot hide a "read" or a "failed".
 */
final class ReminderMessageStatusResolver
{
    /** The closed reason of a job that gave up after its last try; any other reason means not sent. */
    public const string FINAL_FAILURE = 'final_failure';

    public static function resolve(AppointmentReminderMessage $message): ReminderMessageStatus
    {
        $acceptedByMeta = $message->accepted_at !== null
            || $message->sent_at !== null
            || $message->delivered_at !== null
            || $message->read_at !== null
            || $message->failed_at !== null;

        if ($acceptedByMeta) {
            return match (true) {
                $message->failed_at !== null => ReminderMessageStatus::Failed,
                $message->read_at !== null => ReminderMessageStatus::Read,
                $message->delivered_at !== null => ReminderMessageStatus::Delivered,
                default => ReminderMessageStatus::Sent,
            };
        }

        if ($message->rejected_at !== null) {
            return ReminderMessageStatus::Rejected;
        }

        if ($message->closed_at !== null) {
            return ReminderMessageStatus::NotSent;
        }

        return $message->deferrals > 0 ? ReminderMessageStatus::Delayed : ReminderMessageStatus::Queued;
    }

    /** The newest timestamp the message has, for "Last update". */
    public static function lastStatusAt(AppointmentReminderMessage $message): ?CarbonInterface
    {
        $latest = null;

        foreach (['queued_at', 'accepted_at', 'rejected_at', 'sent_at', 'delivered_at', 'read_at', 'failed_at', 'closed_at'] as $column) {
            $value = $message->{$column};

            if ($value instanceof CarbonInterface && ($latest === null || $value->greaterThan($latest))) {
                $latest = $value;
            }
        }

        return $latest;
    }

    /** Status and last update, set on the row before it is saved. */
    public static function refresh(AppointmentReminderMessage $message): void
    {
        $message->status = self::resolve($message);
        $message->last_status_at = self::lastStatusAt($message);
    }
}
