<?php

declare(strict_types=1);

/*
 * Outbound WhatsApp safety layer: one shared budget for every send (GuardedMessageChannel).
 * A send over a limit is delayed on the queue, never dropped. Urgent sends (verification_code,
 * account_locked) may use the reserve and skip the per-number rules.
 * Plan: docs/najdi/audits/whatsapp-sending-safety-plan.md
 */
return [

    // Global windows shared by every send. Standard sends may use (100 - urgent_reserve_percent)%.
    'limits' => [
        'per_second' => 20,
        'per_minute' => 600,
        'per_hour' => 5000,
        'urgent_reserve_percent' => 10,
    ],

    // Per number, standard sends only.
    'recipient' => [
        'min_gap_seconds' => 10,
        'daily_cap' => 10,
    ],

    // Unique numbers messaged in the last 24 hours, against Meta's messaging limit. The lower of
    // this and the limit Meta last reported (admin_settings.whatsapp_messaging_limit) applies.
    'daily_recipient_limit' => 2000,
    'alert_percent' => 80,
    'pause_percent' => 95,

    // How often a send held by the 95% pause checks again.
    'pause_recheck_seconds' => 900,

    // Meta throttle codes (130429, 131056, 131048, 80007): exponential backoff with jitter.
    'meta_throttle_max_deferrals' => 6,
    'meta_backoff' => [
        'base_seconds' => 5,
        'max_seconds' => 300,
    ],
    'meta_pair_backoff' => [
        'base_seconds' => 10,
        'max_seconds' => 600,
    ],

    // After a throughput throttle, standard sends wait this long.
    'meta_throttle_cooldown_seconds' => 30,

    // A deferred message that is not a reminder, an OTP or a subscription notice stops after this.
    'deferral_deadline_hours' => 24,

    'queues' => [
        'urgent' => 'whatsapp-otp',
        'standard' => 'whatsapp',
    ],
];
