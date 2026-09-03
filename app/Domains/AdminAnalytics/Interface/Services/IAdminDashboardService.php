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
     * @return array{total: int, therapists: int, patients: int, admins: int}
     */
    public function onlineStats(): array;

    /**
     * @return list<string>
     */
    public function onlineTherapistNames(): array;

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

    /**
     * @return array{activation: int, reminders: int, total: int}
     */
    public function whatsappMessagesLast24h(): array;
}
