<?php

declare(strict_types=1);

namespace App\Http\Resources\Site\Marketing;

/** Public plan prices and limits for the homepage. */
final class HomePageProps
{
    /**
     * @param  array{periods?: list<int>, plans?: list<array<string, mixed>>}  $preview  SubscriptionPlanPreviewService::buildPreviewPayload()
     * @return array{plans: array{periods: list<int>, plans: list<array<string, mixed>>}}
     */
    public static function make(array $preview): array
    {
        return [
            'plans' => [
                'periods' => array_values(array_map('intval', $preview['periods'] ?? [1, 12])),
                'plans' => array_values(array_map(self::plan(...), $preview['plans'] ?? [])),
            ],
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
