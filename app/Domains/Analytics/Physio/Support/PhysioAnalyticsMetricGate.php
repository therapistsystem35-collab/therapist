<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Physio\Support;

use App\Domains\Subscriptions\Services\FeatureAccessService;
use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;

/**
 * Plan entitlements for Physio analytics metrics.
 *
 * Single answer for every surface that shows analytics (Analysis page,
 * exports, daily briefing) so a metric locked on the page cannot leak
 * through another path.
 */
final class PhysioAnalyticsMetricGate
{
    public const string STAT_CARDS = 'stat_cards';

    public const string SESSION_PEAK_HOURS = 'session_peak_hours';

    public const string SESSION_BUSIEST_DAYS = 'session_busiest_days';

    public const string CASE_OPENED_CLOSED = 'case_opened_closed';

    public const string CASE_COMPLETION_RATE = 'case_completion_rate';

    public const string REMINDERS_SENT = 'reminders_sent';

    public const string UNBOOKED_PATIENTS_LIST = 'unbooked_patients_list';

    public const string NO_SHOW_BY_SLOT = 'no_show_by_slot';

    public const string BOOKING_LEAD_TIME = 'booking_lead_time';

    public const string EXERCISE_USAGE = 'exercise_library_usage';

    public const string CASE_BODY_AREAS = 'case_body_areas';

    public const string CLINICAL_PAIN_CHANGE = 'clinical_pain_change';

    public function __construct(
        private readonly FeatureAccessService $featureAccessService,
    ) {}

    /**
     * @return array<string, bool>
     */
    public function access(int $therapistUserId): array
    {
        $access = [];

        foreach (SubscriptionPlanFeatureCatalog::analyticsMetricKeys() as $key) {
            $access[$key] = $this->featureAccessService->hasAnalyticsMetric($therapistUserId, $key);
        }

        return $access;
    }

    /**
     * The key-insight sentence names the busiest day and the count of
     * mid-treatment patients with nothing booked, so it needs both metrics.
     *
     * @param  array<string, bool>|null  $access  pre-resolved {@see access()} result
     */
    public function allowsKeyInsight(int $therapistUserId, ?array $access = null): bool
    {
        $access ??= $this->access($therapistUserId);

        return ($access[self::SESSION_BUSIEST_DAYS] ?? false)
            && ($access[self::UNBOOKED_PATIENTS_LIST] ?? false);
    }
}
