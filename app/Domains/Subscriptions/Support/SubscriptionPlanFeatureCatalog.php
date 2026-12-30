<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Support;

/**
 * The plan feature catalogue: every key a plan can grant, and the three
 * seeded tiers.
 *
 * Tier intent:
 * - Free Trial (the pilot) demonstrates the product for fourteen days with
 *   every metric except WhatsApp reminders sent, but no WhatsApp automation
 *   (each message costs us money) and no analytics or document exports.
 * - Starter is useful on its own: headline numbers plus the two panels behind
 *   the key insight (they ship together; the insight needs both).
 * - Basic grants everything.
 *
 * Document exports (patient record, case report, income statement,
 * appointment schedules) are granted to every paid tier and locked on the
 * Free Trial.
 *
 * Online booking is a lever that is off on every plan for now. Absent means
 * off, so plans saved before the key existed have no online booking either.
 *
 * @phpstan-type PlanFeatures array{
 *     automation_enabled: bool,
 *     analytics_exports_enabled: bool,
 *     document_exports_enabled: bool,
 *     online_booking_enabled: bool,
 *     analytics_metrics: list<string>,
 * }
 */
final class SubscriptionPlanFeatureCatalog
{
    public const string STARTER_PLAN_NAME = 'Starter';

    public const string BASIC_PLAN_NAME = 'Basic';

    public const string FREE_TRIAL_PLAN_NAME = 'Free Trial';

    /**
     * Metric pairs that only make sense together. The key-insight banner
     * names the busiest day and the mid-treatment count, so it needs both and
     * silently disappears when a plan grants one without the other.
     *
     * @var list<array{0: string, 1: string}>
     */
    public const array METRIC_DEPENDENCY_PAIRS = [
        ['session_busiest_days', 'unbooked_patients_list'],
    ];

    /**
     * @return PlanFeatures
     */
    public static function freeTrialFeatures(): array
    {
        return [
            'automation_enabled' => false,
            'analytics_exports_enabled' => false,
            'document_exports_enabled' => false,
            'online_booking_enabled' => false,
            'analytics_metrics' => array_values(array_diff(self::analyticsMetricKeys(), ['reminders_sent'])),
        ];
    }

    /**
     * @return PlanFeatures
     */
    public static function starterFeatures(): array
    {
        return [
            'automation_enabled' => false,
            'analytics_exports_enabled' => false,
            'document_exports_enabled' => true,
            'online_booking_enabled' => false,
            'analytics_metrics' => [
                'stat_cards',
                'case_completion_rate',
                'unbooked_patients_list',
                'session_busiest_days',
            ],
        ];
    }

    /**
     * @return PlanFeatures
     */
    public static function basicFeatures(): array
    {
        return [
            'automation_enabled' => true,
            'analytics_exports_enabled' => true,
            'document_exports_enabled' => true,
            'online_booking_enabled' => false,
            'analytics_metrics' => self::analyticsMetricKeys(),
        ];
    }

    /**
     * @return array<string, PlanFeatures>
     */
    public static function seededPlanFeaturesByName(): array
    {
        return [
            self::FREE_TRIAL_PLAN_NAME => self::freeTrialFeatures(),
            self::STARTER_PLAN_NAME => self::starterFeatures(),
            self::BASIC_PLAN_NAME => self::basicFeatures(),
        ];
    }

    /**
     * @return list<array{key: string, label: string}>
     */
    public static function analyticsMetricOptions(): array
    {
        return [
            ['key' => 'stat_cards', 'label' => 'Stat cards'],
            ['key' => 'session_peak_hours', 'label' => 'Peak appointment hours'],
            ['key' => 'session_busiest_days', 'label' => 'Busiest days of the week'],
            ['key' => 'case_opened_closed', 'label' => 'Cases opened vs. closed'],
            ['key' => 'case_completion_rate', 'label' => 'Case completion rate'],
            ['key' => 'reminders_sent', 'label' => 'WhatsApp reminders sent'],
            ['key' => 'unbooked_patients_list', 'label' => 'Mid-treatment patients with nothing booked'],
            ['key' => 'no_show_by_slot', 'label' => 'No-show rate by weekday and hour'],
            ['key' => 'booking_lead_time', 'label' => 'Booking lead time'],
            ['key' => 'exercise_library_usage', 'label' => 'Exercise library usage'],
            ['key' => 'case_body_areas', 'label' => 'Body areas of new cases'],
            ['key' => 'clinical_pain_change', 'label' => 'Pain relief vs lasting change'],
        ];
    }

    /**
     * @return list<string>
     */
    public static function analyticsMetricKeys(): array
    {
        return array_column(self::analyticsMetricOptions(), 'key');
    }

    /**
     * @return PlanFeatures
     */
    public static function defaultFeatures(): array
    {
        return [
            'automation_enabled' => false,
            'analytics_exports_enabled' => false,
            'document_exports_enabled' => true,
            'online_booking_enabled' => false,
            'analytics_metrics' => [],
        ];
    }

    /**
     * Combinations an admin can save that leave the therapist with something
     * broken-looking. Warnings, not validation errors: the form still saves.
     *
     * @param  array<string, mixed>|null  $features
     * @return list<string>
     */
    public static function coherenceWarnings(?array $features): array
    {
        $features = self::normalizeForForm($features);
        $metrics = $features['analytics_metrics'];
        $warnings = [];

        if (in_array('reminders_sent', $metrics, true) && ! $features['automation_enabled']) {
            $warnings[] = 'WhatsApp reminders sent is granted but automation is off, so no reminders are sent '
                .'and the card and chart will always show zero.';
        }

        foreach (self::METRIC_DEPENDENCY_PAIRS as [$first, $second]) {
            if (in_array($first, $metrics, true) xor in_array($second, $metrics, true)) {
                $warnings[] = 'The key insight needs both "'.self::labelFor($first).'" and "'
                    .self::labelFor($second).'". With only one granted, the insight will not show.';
            }
        }

        return $warnings;
    }

    /**
     * @param  array<string, mixed>|null  $features
     * @return PlanFeatures
     */
    public static function normalizeForForm(?array $features): array
    {
        $features = is_array($features) ? $features : self::defaultFeatures();
        $allowedKeys = self::analyticsMetricKeys();
        $rawMetrics = $features['analytics_metrics'] ?? [];
        $metrics = array_values(array_unique(array_filter(
            is_array($rawMetrics) ? $rawMetrics : [],
            static fn (mixed $key): bool => is_string($key) && in_array($key, $allowedKeys, true),
        )));

        return [
            'automation_enabled' => (bool) ($features['automation_enabled'] ?? false),
            'analytics_exports_enabled' => (bool) ($features['analytics_exports_enabled'] ?? false),
            // Absent means granted: plans saved before the lever existed kept
            // these exports, and nothing is taken away by this release.
            'document_exports_enabled' => (bool) ($features['document_exports_enabled'] ?? true),
            'online_booking_enabled' => (bool) ($features['online_booking_enabled'] ?? false),
            'analytics_metrics' => $metrics,
        ];
    }

    private static function labelFor(string $key): string
    {
        foreach (self::analyticsMetricOptions() as $option) {
            if ($option['key'] === $key) {
                return $option['label'];
            }
        }

        return $key;
    }
}
