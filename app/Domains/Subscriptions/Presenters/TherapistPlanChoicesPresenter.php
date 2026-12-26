<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Presenters;

use App\Core\Support\EncryptedId;
use App\Domains\Subscriptions\Support\SubscriptionDurationCalculator;
use App\Domains\Subscriptions\Support\TherapistSubscriptionGuard;
use App\Support\Localization\PublicTranslator;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * What the physio subscription page shows of the plan catalogue and the history: plan cards with
 * their tier and feature lines, the best yearly saving, and history rows with date and time labels.
 */
final class TherapistPlanChoicesPresenter
{
    /**
     * @param  list<array<string, mixed>>  $plans  SubscriptionPlanPreviewService plans
     * @param  int|null  $currentPlanId  plan of the latest plan subscription
     * @return list<array<string, mixed>>
     */
    public function plans(array $plans, ?int $currentPlanId = null, ?Carbon $currentEndsAt = null): array
    {
        return array_map(function (array $plan) use ($currentPlanId, $currentEndsAt): array {
            $name = (string) $plan['name'];
            $isStarter = strcasecmp($name, 'Starter') === 0;
            $isBasic = strcasecmp($name, 'Basic') === 0;
            // Sent as a flag: encrypted ids differ on every encode, so the page cannot compare them.
            $plan['is_current'] = (int) $plan['id'] === $currentPlanId;
            $plan['id'] = EncryptedId::encode((int) $plan['id']);
            // The exact end date a payment confirmed now would give, by billing period in months.
            $newEndsAt = [];
            foreach ([1, 12] as $months) {
                $days = SubscriptionDurationCalculator::daysFromMonths($months);
                $newEndsAt[$months] = ($plan['is_current']
                    ? SubscriptionDurationCalculator::renewal($currentEndsAt, $days)
                    : SubscriptionDurationCalculator::fromNow($days))->toIso8601String();
            }
            // An object, or the JSON resource renumbers the keys 1 and 12 into a list.
            $plan['new_ends_at'] = (object) $newEndsAt;
            // True before the end date and during the grace: the period is added to the old end date.
            $plan['adds_to_current_end'] = $plan['is_current'] && $currentEndsAt !== null
                && now()->lte($currentEndsAt->copy()->addDays(TherapistSubscriptionGuard::POST_EXPIRY_GRACE_DAYS));
            $plan['tier'] = $isStarter ? 'starter' : ($isBasic ? 'basic' : 'other');
            $features = [[
                'text' => PublicTranslator::trans('marketing.features.plan_limits', [
                    'patients' => (int) $plan['max_patients'],
                    'count' => (int) $plan['max_patients'],
                    'storage' => $plan['max_storage_label'],
                ]),
                'tone' => 'ok',
            ], [
                'text' => __('marketing.features.plan_feature_appointments_records'),
                'tone' => 'ok',
            ], [
                'text' => __('marketing.features.plan_feature_cases_sessions'),
                'tone' => 'ok',
            ], [
                'text' => __('marketing.features.plan_feature_progress_reports'),
                'tone' => 'ok',
            ]];

            if ($isStarter) {
                $features[] = ['text' => __('marketing.features.plan_feature_partial_analytics'), 'tone' => 'ok'];
                $features[] = ['text' => __('marketing.features.plan_feature_whatsapp_reminders'), 'tone' => 'unavailable'];
            } elseif ($isBasic) {
                $features[] = ['text' => __('marketing.features.plan_feature_full_analytics'), 'tone' => 'ok'];
                $features[] = ['text' => __('marketing.features.plan_feature_whatsapp_reminders'), 'tone' => 'highlight'];
            }

            $plan['features'] = $features;

            return $plan;
        }, $plans);
    }

    /**
     * The largest yearly saving over monthly billing, in whole percent (0 when no plan offers both).
     *
     * @param  list<array<string, mixed>>  $plans
     */
    public function maximumYearlySaving(array $plans): int
    {
        $maximum = 0;

        foreach ($plans as $plan) {
            $monthly = $plan['periods']['1'] ?? null;
            $yearly = $plan['periods']['12'] ?? null;

            if (! is_array($monthly) || ! is_array($yearly) || ! ($monthly['available'] ?? false) || ! ($yearly['available'] ?? false)) {
                continue;
            }

            $monthlyPrice = (float) ($monthly['discounted_display_total'] ?? $monthly['base_display_total'] ?? 0);
            $yearlyTotal = (float) ($yearly['discounted_total'] ?? $yearly['base_total'] ?? 0);
            $yearlyMonthlyEquivalent = $yearlyTotal / 12;

            if ($monthlyPrice > 0 && $yearlyMonthlyEquivalent < $monthlyPrice) {
                $maximum = max($maximum, (int) round((($monthlyPrice - $yearlyMonthlyEquivalent) / $monthlyPrice) * 100));
            }
        }

        return $maximum;
    }

    /**
     * @param  array<string, mixed>  $row  TherapistSubscriptionHistoryService row
     * @return array<string, mixed>
     */
    public function historyRow(array $row): array
    {
        $raw = str_replace("\u{00a0}", ' ', (string) ($row['created_at'] ?? '—'));
        $created = null;

        if ($raw !== '—') {
            try {
                $created = Carbon::createFromFormat('Y-m-d H:i', $raw);
            } catch (Throwable) {
                $created = null;
            }
        }

        $receipt = $row['receipt_payment_id'] ?? null;
        unset($row['sort_at'], $row['receipt_payment_id']);
        $row['receipt_url'] = $receipt === null ? null : '/api/physio/subscription/payments/'.EncryptedId::encode((int) $receipt).'/receipt';
        $row['id'] = EncryptedId::encode((int) $row['id']);
        $row['date_label'] = $created?->format('M j, Y');
        $row['time_label'] = $created?->format('g:i A');
        $variant = (string) ($row['status_variant'] ?? '');
        $row['status_variant'] = in_array($variant, ['success', 'info', 'gray'], true) ? $variant : 'danger';

        return $row;
    }
}
