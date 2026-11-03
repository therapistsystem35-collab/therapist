<?php

declare(strict_types=1);

namespace App\Http\Resources\Site\Marketing;

/**
 * The page data of /{locale}/home beyond chrome and seo: the public plans (prices and limits,
 * no copy: React builds each card's feature list like partials/public-subscription-plans did)
 * and the waiting-list form, or null while the waiting list is closed.
 */
final class HomePageProps
{
    /**
     * @param  array{periods?: list<int>, plans?: list<array<string, mixed>>}  $preview  SubscriptionPlanPreviewService::buildPreviewPayload()
     * @return array{plans: array{periods: list<int>, plans: list<array<string, mixed>>}, waitingList: array<string, mixed>|null}
     */
    public static function make(array $preview, bool $showWaitingList): array
    {
        return [
            'plans' => [
                'periods' => array_values(array_map('intval', $preview['periods'] ?? [1, 12])),
                'plans' => array_values(array_map(self::plan(...), $preview['plans'] ?? [])),
            ],
            'waitingList' => $showWaitingList ? [
                'action' => route('waiting-list.store'),
                'phoneCountriesUrl' => route('waiting-list.phone-countries'),
                'limits' => [
                    'fullName' => (int) config('waiting_list.limits.full_name_max', 120),
                    'phone' => (int) config('waiting_list.limits.phone_max', 30),
                    'email' => (int) config('waiting_list.limits.email_max', 254),
                ],
            ] : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $plan
     * @return array<string, mixed>
     */
    private static function plan(array $plan): array
    {
        $name = (string) $plan['name'];
        $contactOnly = (float) ($plan['monthly_price'] ?? 0) <= 0;
        $periods = [];

        foreach ((array) ($plan['periods'] ?? []) as $months => $period) {
            $discounted = (bool) ($period['has_discount'] ?? false);
            $supporting = (string) ($period['supporting_price_label'] ?? '');

            $periods[(string) $months] = [
                'available' => (bool) ($period['available'] ?? false),
                'price' => (string) ($discounted ? $period['discounted_display_label'] : $period['base_display_label']),
                'originalPrice' => $discounted ? (string) $period['base_display_label'] : null,
                'supporting' => $supporting !== '' ? $supporting : null,
                'discount' => $discounted && is_array($period['discount'] ?? null)
                    ? ['label' => (string) $period['discount']['label'], 'expiry' => (string) $period['discount']['expiry_label']]
                    : null,
            ];
        }

        return [
            'id' => (int) $plan['id'],
            'name' => $name,
            'recommended' => strcasecmp($name, 'Basic') === 0,
            'contactOnly' => $contactOnly,
            'tier' => match (true) {
                strcasecmp($name, 'Starter') === 0 => 'starter',
                strcasecmp($name, 'Basic') === 0 => 'basic',
                default => 'other',
            },
            'maxPatients' => (int) ($plan['max_patients'] ?? 0),
            'storage' => (string) ($plan['max_storage_label'] ?? ''),
            'periods' => $contactOnly ? [] : $periods,
        ];
    }
}
