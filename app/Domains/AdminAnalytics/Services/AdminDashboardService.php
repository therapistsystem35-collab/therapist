<?php

declare(strict_types=1);

namespace App\Domains\AdminAnalytics\Services;

use App\Domains\AdminAnalytics\Interface\Services\IAdminDashboardService;
use App\Domains\AdminAnalytics\Support\AdminDashboardActivityPresenter;
use App\Domains\Storage\Interface\Services\IStorageService;
use App\Domains\Subscriptions\Interface\Repositories\IPaymentRepository;
use App\Domains\System_Loggings\Interface\Repositories\IAuditLogRepository;
use App\Domains\Therapists\Interface\Repositories\ITherapistRepository;
use App\Domains\Users\Interface\Repositories\IUserPresenceRepository;
use App\Domains\Users\Models\User;
use App\Domains\Users\Presenters\UserNamePresenter;

final class AdminDashboardService implements IAdminDashboardService
{
    private const ATTENTION_STATS_CACHE_KEY = 'admin:dashboard:attention_stats';

    private const ATTENTION_STATS_CACHE_TTL = 60;

    private const WHATSAPP_24H_CACHE_KEY = 'admin:dashboard:whatsapp_messages_24h';

    private const WHATSAPP_24H_CACHE_TTL = 60;

    private const int ONLINE_WINDOW_MINUTES = 5;

    public function __construct(
        private readonly ITherapistRepository $therapistRepository,
        private readonly IPaymentRepository $paymentRepository,
        private readonly IStorageService $storageService,
        private readonly IAuditLogRepository $auditLogRepository,
        private readonly IUserPresenceRepository $userPresenceRepository,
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

    /**
     * @return array{total: int, therapists: int, patients: int, admins: int}
     */
    public function onlineStats(): array
    {
        return $this->userPresenceRepository->countSeenSince(
            now()->subMinutes(self::ONLINE_WINDOW_MINUTES),
        );
    }

    /**
     * @return list<string>
     */
    public function onlineTherapistNames(): array
    {
        return $this->userPresenceRepository
            ->listTherapistsSeenSince(now()->subMinutes(self::ONLINE_WINDOW_MINUTES))
            ->map(static fn (User $user): string => UserNamePresenter::format($user))
            ->values()
            ->all();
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

    public function whatsappMessagesLast24h(): array
    {
        return cache()->remember(
            self::WHATSAPP_24H_CACHE_KEY,
            self::WHATSAPP_24H_CACHE_TTL,
            fn (): array => $this->auditLogRepository->countAutomatedWhatsAppMessagesSince(
                now()->subDay(),
            ),
        );
    }
}
