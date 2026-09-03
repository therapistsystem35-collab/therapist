<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Services;

use App\Domains\Subscriptions\Interface\Repositories\IPaymentRepository;
use App\Domains\Subscriptions\Interface\Services\IAdminBillingService;
use App\Domains\Subscriptions\Models\Payment;
use App\Domains\Subscriptions\Support\AdminDashboardMetricFormatter;
use App\Domains\Subscriptions\Support\PaymentTableRowFormatter;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

final class AdminBillingService implements IAdminBillingService
{
    public const string STATS_GLOBAL_CACHE_KEY = 'admin:billing:stats_global';

    public const string MONTHLY_REVENUE_CACHE_PREFIX = 'admin:dashboard:monthly_revenue:';

    public function __construct(
        private readonly IPaymentRepository $paymentRepository,
    ) {}

    public function listAll(array $filters): Collection
    {
        return $this->paymentRepository
            ->listAll($filters)
            ->map(static fn (Payment $payment): array => PaymentTableRowFormatter::formatAdminRow($payment))
            ->values();
    }

    public function paginateAll(array $filters, int $perPage, int $page = 1): LengthAwarePaginator
    {
        return $this->paymentRepository
            ->paginateAll($filters, $perPage, $page)
            ->through(static fn (Payment $payment): array => PaymentTableRowFormatter::formatAdminRow($payment));
    }

    public function countAll(): int
    {
        return $this->paymentRepository->countAll();
    }

    public function statsGlobal(): array
    {
        return cache()->remember(
            self::STATS_GLOBAL_CACHE_KEY,
            60,
            fn (): array => $this->paymentRepository->statsGlobal(),
        );
    }

    public function monthlyRevenueDashboardStats(): array
    {
        $now = now();

        return cache()->remember(
            self::MONTHLY_REVENUE_CACHE_PREFIX.$now->format('Y-m'),
            60,
            function () use ($now): array {
                $prior = $now->copy()->subMonth();

                $currentAmount = $this->paymentRepository->sumPaidRevenueForCalendarMonth(
                    (int) $now->year,
                    (int) $now->month,
                );

                $priorAmount = $this->paymentRepository->sumPaidRevenueForCalendarMonth(
                    (int) $prior->year,
                    (int) $prior->month,
                );

                $hasPriorData = $priorAmount > 0;
                $changeLabel = null;
                $changePositive = true;

                if ($hasPriorData) {
                    $changePercent = (($currentAmount - $priorAmount) / $priorAmount) * 100;
                    $changeLabel = sprintf('%+.1f%%', $changePercent);
                    $changePositive = $changePercent >= 0;
                }

                return [
                    'current_amount' => $currentAmount,
                    'prior_amount' => $priorAmount,
                    'current_label' => AdminDashboardMetricFormatter::formatCompactCurrency($currentAmount),
                    'prior_label' => AdminDashboardMetricFormatter::formatCompactCurrency($priorAmount),
                    'has_prior_data' => $hasPriorData,
                    'change_label' => $changeLabel,
                    'change_positive' => $changePositive,
                ];
            },
        );
    }
}
