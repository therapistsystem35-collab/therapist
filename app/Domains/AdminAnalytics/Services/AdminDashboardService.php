<?php

declare(strict_types=1);

namespace App\Domains\AdminAnalytics\Services;

use App\Domains\AdminAnalytics\Interface\Services\IAdminDashboardService;
use App\Domains\AdminAnalytics\Support\AdminDashboardActivityPresenter;
use App\Domains\Storage\Interface\Services\IStorageService;
use App\Domains\Subscriptions\Interface\Repositories\IPaymentRepository;
use App\Domains\System_Loggings\Interface\Repositories\IAuditLogRepository;
use App\Domains\Therapists\Interface\Repositories\ITherapistRepository;

final class AdminDashboardService implements IAdminDashboardService
{
    private const ATTENTION_STATS_CACHE_KEY = 'admin:dashboard:attention_stats';

    private const ATTENTION_STATS_CACHE_TTL = 60;

    public function __construct(
        private readonly ITherapistRepository $therapistRepository,
        private readonly IPaymentRepository $paymentRepository,
        private readonly IStorageService $storageService,
        private readonly IAuditLogRepository $auditLogRepository,
    ) {}

    public function attentionStats(): array
    {
        return cache()->remember(
            self::ATTENTION_STATS_CACHE_KEY,
            self::ATTENTION_STATS_CACHE_TTL,
            function (): array {
                $storageStats = $this->storageService->getSystemStats();

                return [
                    'expired_subscriptions' => $this->therapistRepository->countExpiredSubscriptions(),
                    'payment_alerts' => $this->paymentRepository->countFailedOrOverdueSince(now()->subHours(48)),
                    'high_storage_users' => (int) ($storageStats['at_limit_count'] ?? 0)
                        + (int) ($storageStats['near_limit_count'] ?? 0),
                    'pending_activations' => $this->therapistRepository->countPendingActivation(),
                ];
            },
        );
    }

    public function recentActivity(int $limit = 5): array
    {
        return cache()->remember(
            'admin:dashboard:recent_activity:'.$limit,
            30,
            function () use ($limit): array {
                return $this->auditLogRepository
                    ->listRecent(max(1, min($limit, 20)))
                    ->map(static fn ($log): array => AdminDashboardActivityPresenter::present($log))
                    ->values()
                    ->all();
            },
        );
    }
}
