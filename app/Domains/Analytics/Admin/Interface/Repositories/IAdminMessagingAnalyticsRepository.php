<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Interface\Repositories;

use App\Core\Analytics\DTO\AnalyticsPeriod;

interface IAdminMessagingAnalyticsRepository
{
    /**
     * WhatsApp activity per bucket and template key. Uses outbound_messages and,
     * before that table has data, the audit log (sent and failed only).
     *
     * @return list<array{bucket_key: string, template_key: string, sent: int, delivered: int, failed: int}>
     */
    public function series(AnalyticsPeriod $period): array;

    /** @return array{sent: int, failed: int, total: int} */
    public function totals(AnalyticsPeriod $period, bool $previous = false): array;

    /** First day delivery receipts were stored, or null. */
    public function deliveryTrackingStartedOn(): ?string;

    /** @return array<int, int> therapist user id => messages sent in the period */
    public function sentByTherapist(AnalyticsPeriod $period): array;

    /** @return array<int, int> therapist user id => final reminder failures in the period */
    public function failedRemindersByTherapist(AnalyticsPeriod $period): array;
}
