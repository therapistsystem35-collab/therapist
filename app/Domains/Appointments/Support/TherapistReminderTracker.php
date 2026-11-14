<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Support;

use App\Domains\Appointments\DTO\TherapistReminderStepData;
use App\Domains\Appointments\Enums\TherapistReminderLabel;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DateTimeZone;

/**
 * The four-step reminder tracker (Scheduled, Sent, Delivered, Read) for one label. Pure: times are
 * passed in and formatted in the given zone. A time is shown only on a reached step, and the
 * Scheduled step never has one. On Not delivered the third step reads "Not delivered" and is
 * marked as the problem; on No confirmation yet it reads "No confirmation yet" and is marked as
 * waiting (not a failure: WhatsApp may still deliver it).
 */
final class TherapistReminderTracker
{
    public const string STEP_SCHEDULED = 'scheduled';

    public const string STEP_SENT = 'sent';

    public const string STEP_DELIVERED = 'delivered';

    public const string STEP_READ = 'read';

    private const string TIME_FORMAT = 'M j, g:i A';

    /**
     * @return list<TherapistReminderStepData>
     */
    public static function steps(
        TherapistReminderLabel $label,
        ?CarbonInterface $sentAt,
        ?CarbonInterface $deliveredAt,
        ?CarbonInterface $readAt,
        DateTimeZone $zone,
    ): array {
        $sent = $label !== TherapistReminderLabel::Scheduled;
        $delivered = in_array($label, [TherapistReminderLabel::Delivered, TherapistReminderLabel::Read], true);
        $read = $label === TherapistReminderLabel::Read;

        return [
            new TherapistReminderStepData(self::STEP_SCHEDULED, 'Scheduled', true, null, false),
            new TherapistReminderStepData(self::STEP_SENT, 'Sent', $sent, $sent ? self::time($sentAt, $zone) : null, false),
            match ($label) {
                TherapistReminderLabel::NotDelivered => new TherapistReminderStepData(self::STEP_DELIVERED, 'Not delivered', false, null, true),
                TherapistReminderLabel::NoConfirmation => new TherapistReminderStepData(self::STEP_DELIVERED, 'No confirmation yet', false, null, false, true),
                default => new TherapistReminderStepData(self::STEP_DELIVERED, 'Delivered', $delivered, $delivered ? self::time($deliveredAt, $zone) : null, false),
            },
            new TherapistReminderStepData(self::STEP_READ, 'Read', $read, $read ? self::time($readAt, $zone) : null, false),
        ];
    }

    /**
     * @param  list<TherapistReminderStepData>  $steps
     */
    public static function progress(array $steps): int
    {
        return count(array_filter($steps, static fn (TherapistReminderStepData $step): bool => $step->reached));
    }

    /**
     * @param  list<TherapistReminderStepData>  $steps
     */
    public static function latestEvent(array $steps): ?string
    {
        foreach (array_reverse($steps) as $step) {
            if ($step->reached && $step->time !== null) {
                return $step->label.' · '.$step->time;
            }
        }

        return null;
    }

    private static function time(?CarbonInterface $at, DateTimeZone $zone): ?string
    {
        return $at !== null ? CarbonImmutable::instance($at)->setTimezone($zone)->format(self::TIME_FORMAT) : null;
    }
}
