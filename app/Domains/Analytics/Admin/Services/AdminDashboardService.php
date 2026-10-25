<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Services;

use App\Core\Audit\Repositories\AuditLogRepository;
use App\Domains\Analytics\Admin\Support\AdminDashboardActivityPresenter;
use App\Domains\Storage\Services\StorageService;
use App\Domains\Subscriptions\Repositories\PaymentRepository;
use App\Domains\Therapists\Repositories\TherapistRepository;

final class AdminDashboardService
{
    public const string ATTENTION_STATS_CACHE_KEY = 'admin:dashboard:attention_stats';

    private const ATTENTION_STATS_CACHE_TTL = 60;

    public const string WHATSAPP_24H_CACHE_KEY = 'admin:dashboard:whatsapp_messages_24h';

    private const WHATSAPP_24H_CACHE_TTL = 60;

    public const string RECENT_ACTIVITY_CACHE_PREFIX = 'admin:dashboard:recent_activity:';

    /** Limits the Dashboard page may request (forget must cover them). */
    private const RECENT_ACTIVITY_LIMITS = [5, 20];

    public function __construct(
        private readonly TherapistRepository $therapistRepository,
        private readonly PaymentRepository $paymentRepository,
        private readonly StorageService $storageService,
        private readonly AuditLogRepository $auditLogRepository,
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
            self::RECENT_ACTIVITY_CACHE_PREFIX.$limit,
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

    /**
     * Drop TTL cards after therapist / payment / storage / audit writes so the
     * Admin Dashboard does not wait out 30–60s stale windows (P6-01).
     */
    public static function forgetCaches(): void
    {
        cache()->forget(self::ATTENTION_STATS_CACHE_KEY);
        cache()->forget(self::WHATSAPP_24H_CACHE_KEY);

        foreach (self::RECENT_ACTIVITY_LIMITS as $limit) {
            cache()->forget(self::RECENT_ACTIVITY_CACHE_PREFIX.$limit);
        }
    }
}
