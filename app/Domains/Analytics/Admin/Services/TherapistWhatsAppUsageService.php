<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Services;

use App\Core\Audit\Repositories\AuditLogRepository;
use App\Domains\Analytics\Admin\DTO\TherapistWhatsAppUsageDTO;
use App\Domains\Analytics\Admin\Support\AdminAnalyticsDateRangeResolver;
use Carbon\Carbon;

/**
 * Admin analytics read-model over WhatsApp-related audit events.
 * Lives with Admin analytics (date-range presets), not in the audit sink domain.
 */
final class TherapistWhatsAppUsageService
{
    public function __construct(
        private readonly AuditLogRepository $auditLogRepository,
        private readonly AdminAnalyticsDateRangeResolver $dateRangeResolver,
    ) {}

    public function getUsage(
        int $therapistUserId,
        string $period,
        ?string $dateFrom,
        ?string $dateTo,
    ): TherapistWhatsAppUsageDTO {
        $fromInput = $dateFrom ?? '';
        $toInput = $dateTo ?? '';
        $isCustom = ! blank($fromInput) && ! blank($toInput);

        [$from, $to] = $this->dateRangeResolver->resolve($period, $fromInput, $toInput);

        $counts = $this->auditLogRepository->whatsAppUsageCounts($therapistUserId, $from, $to);

        return new TherapistWhatsAppUsageDTO(
            activation: $counts['activation'],
            reminders: $counts['reminders'],
            total: $counts['activation'] + $counts['reminders'],
            periodLabel: $this->periodLabel($period, $from, $to, $isCustom),
        );
    }

    private function periodLabel(string $period, Carbon $from, Carbon $to, bool $isCustom): string
    {
        if ($isCustom) {
            return $from->toDateString().' to '.$to->toDateString();
        }

        return match ($period) {
            'daily' => 'Today',
            'weekly' => 'This week',
            'yearly' => 'This year',
            default => 'This month',
        };
    }
}
