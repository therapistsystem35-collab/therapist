<?php

declare(strict_types=1);

namespace App\Domains\AdminAnalytics\Interface\Services;

interface IAdminDashboardService
{
    /**
     * @return array{
     *     expired_subscriptions: int,
     *     payment_alerts: int,
     *     high_storage_users: int,
     *     pending_activations: int,
     * }
     */
    public function attentionStats(): array;

    /**
     * @return list<array{
     *     text: string,
     *     meta: string,
     *     time: string,
     *     badge_label: string,
     *     badge_variant: string,
     * }>
     */
    public function recentActivity(int $limit = 5): array;
}
