<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Support;

final class SubscriptionPlanFeatureCatalog
{
    public const string STARTER_PLAN_NAME = 'Starter';

    public const string BASIC_PLAN_NAME = 'Basic';

    /**
     * @return array{
     *     automation_enabled: bool,
     *     analytics_exports_enabled: bool,
     *     analytics_metrics: list<string>,
     * }
     */
    public static function starterFeatures(): array
    {
        return [
            'automation_enabled' => false,
            'analytics_exports_enabled' => false,
            'analytics_metrics' => [
                'stat_cards',
                'session_status_breakdown',
                'case_body_areas',
                'case_severity',
                'case_completion_rate',
            ],
        ];
    }

    /**
     * @return array{
     *     automation_enabled: bool,
     *     analytics_exports_enabled: bool,
     *     analytics_metrics: list<string>,
     * }
     */
    public static function basicFeatures(): array
    {
        return [
            'automation_enabled' => true,
            'analytics_exports_enabled' => true,
            'analytics_metrics' => [
                'stat_cards',
                'session_status_breakdown',
                'session_peak_hours',
                'session_busiest_days',
                'case_opened_closed',
                'case_body_areas',
                'case_severity',
                'case_completion_rate',
                'inactive_patients_list',
                'reminders_sent',
            ],
        ];
    }

    /**
     * @return array<string, array{
     *     automation_enabled: bool,
     *     analytics_exports_enabled: bool,
     *     analytics_metrics: list<string>,
     * }>
     */
    public static function seededPlanFeaturesByName(): array
    {
        return [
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
            ['key' => 'session_status_breakdown', 'label' => 'Session status breakdown'],
            ['key' => 'session_peak_hours', 'label' => 'Peak appointment hours'],
            ['key' => 'session_busiest_days', 'label' => 'Busiest days of the week'],
            ['key' => 'case_opened_closed', 'label' => 'Cases opened vs. closed'],
            ['key' => 'case_body_areas', 'label' => 'Case body areas'],
            ['key' => 'case_severity', 'label' => 'Case severity levels'],
            ['key' => 'case_completion_rate', 'label' => 'Case completion rate'],
            ['key' => 'inactive_patients_list', 'label' => 'Inactive-patients list'],
            ['key' => 'reminders_sent', 'label' => 'WhatsApp reminders sent'],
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
     * @return array{
     *     automation_enabled: bool,
     *     analytics_exports_enabled: bool,
     *     analytics_metrics: list<string>,
     * }
     */
    public static function defaultFeatures(): array
    {
        return [
            'automation_enabled' => false,
            'analytics_exports_enabled' => false,
            'analytics_metrics' => [],
        ];
    }

    /**
     * @param  array<string, mixed>|null  $features
     * @return array{
     *     automation_enabled: bool,
     *     analytics_exports_enabled: bool,
     *     analytics_metrics: list<string>,
     * }
     */
    public static function normalizeForForm(?array $features): array
    {
        $features = is_array($features) ? $features : self::defaultFeatures();
        $allowedKeys = self::analyticsMetricKeys();
        $metrics = array_values(array_unique(array_filter(
            $features['analytics_metrics'] ?? [],
            static fn (mixed $key): bool => is_string($key) && in_array($key, $allowedKeys, true),
        )));

        return [
            'automation_enabled' => (bool) ($features['automation_enabled'] ?? false),
            'analytics_exports_enabled' => (bool) ($features['analytics_exports_enabled'] ?? false),
            'analytics_metrics' => $metrics,
        ];
    }
}
