<?php

declare(strict_types=1);

namespace App\Filament\Physio\Support;

/**
 * A plan feature that gates a whole Physio page. A page names its feature through
 * LocksBehindPlanFeature::gatedPlanFeature(); PhysioFeatureLock answers whether it is locked for
 * the signed-in therapist and which plan unlocks it, for the page's lock screen and its sidebar
 * item alike.
 */
enum PhysioPlanFeature: string
{
    /** automation_enabled: WhatsApp appointment reminders. */
    case WhatsAppReminders = 'whatsapp_reminders';

    /** The feature's name in a sentence ("WhatsApp reminders are on the Basic plan."). */
    public function label(): string
    {
        return match ($this) {
            self::WhatsAppReminders => 'WhatsApp reminders',
        };
    }

    /** One or two sentences for the sidebar upsell dialog: what the feature does for the therapist. */
    public function upsellDescription(): string
    {
        return match ($this) {
            self::WhatsAppReminders => 'TheraLink sends your patients a WhatsApp reminder before each appointment and shows whether it was delivered and read. Your reminder history is saved and comes back when you upgrade.',
        };
    }
}
