<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Services;

use App\Domains\Analytics\Admin\DTO\AdminAnalyticsFilterData;
use App\Domains\Analytics\Admin\Interface\Repositories\IAdminAnalyticsRepository;
use App\Domains\Analytics\Admin\Support\AdminAnalyticsDateRangeResolver;

final class AdminAnalyticsService
{
    /** @deprecated Retained until subscription cache listeners migrate to section cache keys. */
    public const CACHE_PREFIX = 'admin-analytics';

    public function __construct(
        private readonly IAdminAnalyticsRepository $repository,
        private readonly AdminAnalyticsDateRangeResolver $dateRangeResolver,
        private readonly AdminAnalyticsSectionCache $cache,
    ) {}

    public function cacheTtlSeconds(): int
    {
        return AdminAnalyticsSectionCache::TTL_SECONDS;
    }

    public function buildFilter(
        string $preset,
        string $dateFrom = '',
        string $dateTo = '',
        bool $compare = true,
        ?int $planId = null,
        ?int $therapistId = null,
    ): AdminAnalyticsFilterData {
        $preset = match ($preset) {
            'daily', 'weekly' => '7_days',
            'monthly' => '30_days',
            'yearly' => '12_months',
            default => $preset,
        };

        return $this->dateRangeResolver->resolve($preset, $dateFrom, $dateTo, $compare, $planId, $therapistId);
    }

    /** @return array<string, mixed> */
    public function getOverview(AdminAnalyticsFilterData $filter): array
    {
        return $this->cache->remember('overview', $filter, function () use ($filter): array {
            return $this->presentOverview($this->repository->overview($filter), $filter->compare);
        });
    }

    /** @return array{plans: list<array{id:int,name:string}>, therapists: list<array{id:int,name:string}>} */
    public function getFilterOptions(): array
    {
        return $this->repository->filterOptions();
    }

    /** @param array<string, mixed> $raw @return array<string, mixed> */
    private function presentOverview(array $raw, bool $compare): array
    {
        $current = $raw['current'] ?? [];
        $previous = $raw['previous'] ?? [];
        $state = $raw['current_state'] ?? [];

        return [
            'current_state' => [
                $this->currentCard('active_therapists', 'Active therapists', (int) ($state['active_therapists'] ?? 0)),
                $this->currentCard('paying_subscriptions', 'Paying subscriptions', (int) ($state['paying_subscriptions'] ?? 0)),
                $this->currentCard('active_trials', 'Active trials', (int) ($state['active_trials'] ?? 0)),
                $this->currentCard('patients', 'Patients', (int) ($current['patients'] ?? 0), false),
            ],
            'events' => [
                $this->eventCard('new_patients', 'New patients', $current, $previous, $compare),
                $this->eventCard('appointments', 'Appointments', $current, $previous, $compare),
                $this->eventCard('reminders_sent', 'Reminders sent', $current, $previous, $compare),
                $this->eventCard('send_success_rate', AdminAnalyticsDefinitionsService::REMINDER_RATE_LABEL, $current, $previous, $compare, '%', AdminAnalyticsDefinitionsService::REMINDER_RATE_TOOLTIP),
            ],
            'revenue' => $this->currencyCards(
                (array) ($current['revenue'] ?? []),
                (array) ($previous['revenue'] ?? []),
                (array) ($current['average_revenue'] ?? []),
                $compare,
            ),
            'refunds' => (array) ($current['refunds'] ?? []),
        ];
    }

    /** @return array<string, mixed> */
    private function currentCard(string $key, string $label, int $value, bool $badge = true): array
    {
        return ['key' => $key, 'label' => $label, 'value' => $value, 'current_badge' => $badge, 'change' => null];
    }

    /** @param array<string, mixed> $current @param array<string, mixed> $previous @return array<string, mixed> */
    private function eventCard(
        string $key,
        string $label,
        array $current,
        array $previous,
        bool $compare,
        string $suffix = '',
        ?string $tooltip = null,
    ): array {
        $value = $current[$key] ?? 0;
        $prior = $previous[$key] ?? 0;

        return [
            'key' => $key,
            'label' => $label,
            'value' => $value,
            'suffix' => $suffix,
            'tooltip' => $tooltip,
            'current_badge' => false,
            'change' => $compare ? $this->change((float) ($value ?? 0), (float) ($prior ?? 0)) : null,
        ];
    }

    /** @param list<array{currency:string,amount:float}> $current @param list<array{currency:string,amount:float}> $previous @param list<array{currency:string,amount:float}> $averages */
    private function currencyCards(array $current, array $previous, array $averages, bool $compare): array
    {
        $prior = collect($previous)->keyBy('currency');
        $average = collect($averages)->keyBy('currency');

        return collect($current)->map(function (array $row) use ($prior, $average, $compare): array {
            $currency = (string) $row['currency'];
            $amount = (float) $row['amount'];
            $previousAmount = (float) ($prior->get($currency)['amount'] ?? 0);

            return [
                'currency' => $currency,
                'amount' => $amount,
                'average_per_paying_therapist' => (float) ($average->get($currency)['amount'] ?? 0),
                'change' => $compare ? $this->change($amount, $previousAmount) : null,
            ];
        })->values()->all();
    }

    /** @return array{absolute:float,percent:float|null,direction:string,label:string} */
    private function change(float $current, float $previous): array
    {
        $absolute = $current - $previous;
        $direction = $absolute > 0 ? 'up' : ($absolute < 0 ? 'down' : 'neutral');
        $percent = $previous == 0.0 ? null : round(($absolute / abs($previous)) * 100, 1);

        return [
            'absolute' => $absolute,
            'percent' => $percent,
            'direction' => $direction,
            'label' => ($absolute > 0 ? '+' : '').$this->number($absolute).' · '.($percent === null ? '—' : (($percent > 0 ? '+' : '').$this->number($percent).'%')),
        ];
    }

    private function number(float $value): string
    {
        return fmod($value, 1.0) === 0.0 ? number_format($value, 0) : number_format($value, 1);
    }
}
