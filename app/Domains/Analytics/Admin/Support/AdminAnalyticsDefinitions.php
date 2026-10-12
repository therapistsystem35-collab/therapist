<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Support;

use App\Core\Analytics\Support\AnalyticsPeriodResolver;

/**
 * The single source of truth for Admin Analytics product rules, thresholds and
 * labels. Constants only: SQL lives in the repositories, which read these.
 *
 *  Subscribed     enabled account with an unexpired active subscription
 *  Active week   users.last_seen_at within ACTIVE_WINDOW_DAYS
 *  Paying        subscribed, non-trial plan, at least one paid non-demo payment
 *  Complimentary subscribed, non-trial plan, no real payment (admin granted)
 *  Trial         subscribed on a free-trial plan
 *  In grace      within GRACE_DAYS after expiry (or on an auto-grace subscription); never paying
 *  Expiring      0-7 and 8-30 days, exclusive buckets
 *  Cancelled     subscriptions.status = cancelled
 */
final class AdminAnalyticsDefinitions
{
    public const string PLATFORM_TIMEZONE = AnalyticsPeriodResolver::PLATFORM_TIMEZONE;

    public const string ACTIVE_SUBSCRIPTION_STATUS = 'active';

    public const string DEMO_PAYMENT_PROVIDER = 'demo';

    public const int GRACE_DAYS = 3;

    public const int ACTIVE_WINDOW_DAYS = 7;

    public const int AT_RISK_DAYS = 30;

    public const int EXPIRING_SOON_DAYS = 7;

    public const int EXPIRING_DAYS = 30;

    public const int POWER_SESSIONS_PER_WEEK = 10;

    public const int ATTENTION_EXPIRING_INACTIVE_DAYS = 7;

    public const int ATTENTION_PAYING_INACTIVE_DAYS = 14;

    public const int ATTENTION_TRIAL_NO_PATIENT_DAYS = 7;

    public const int ATTENTION_REMINDER_FAILURES = 3;

    /** First day appointment status changes are recorded; earlier rows all read as auto-completed. */
    public const string STATUS_HISTORY_STARTS = '2026-09-27';

    /**
     * appointment_status_events.source of the latest completed transition. A completed
     * appointment with this source is therapist-confirmed; any other source, or no event
     * (history starts 2026-09-27), is auto-completed.
     */
    public const string SOURCE_CONFIRMED = 'therapist';

    public const string REMINDER_RATE_LABEL = 'Send success rate';

    public const string REMINDER_RATE_TOOLTIP = 'Accepted by WhatsApp provider. Does not confirm the patient received it.';

    public const array PATIENT_BINS = [[0, 0, '0'], [1, 5, '1 to 5'], [6, 15, '6 to 15'], [16, 30, '16 to 30'], [31, 60, '31 to 60'], [61, null, '61+']];

    public const array SESSION_BINS = [[0, 0, '0'], [1, 10, '1 to 10'], [11, 30, '11 to 30'], [31, 60, '31 to 60'], [61, 120, '61 to 120'], [121, null, '121+']];

    public const array WHATSAPP_GROUPS = [
        'all' => null,
        'reminder_clinic' => ['reminder_clinic'],
        'reminder_private' => ['reminder_private'],
        'activation' => ['activation'],
        'subscription_expiry' => ['subscription_expiry'],
    ];

    public const array ATTENTION_REASONS = [
        'expiring_inactive' => 'Expiring in 7 days and inactive',
        'paying_inactive' => 'Paying but inactive',
        'in_grace' => 'In grace',
        'trial_no_patient' => 'Trial with no patient',
        'account_not_claimed' => 'Account not claimed',
        'no_patient' => 'No patient yet',
        'no_appointment' => 'No appointment yet',
        'reminders_failing' => 'Reminders failing',
    ];
}
