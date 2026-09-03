<?php

declare(strict_types=1);

namespace App\Domains\System_Loggings\Services;

use App\Domains\AdminAnalytics\Support\AdminAnalyticsDateRangeResolver;
use App\Domains\System_Loggings\DTO\TherapistWhatsAppUsageDTO;
use App\Domains\System_Loggings\Interface\Repositories\IAuditLogRepository;
use App\Domains\System_Loggings\Interface\Services\ITherapistWhatsAppUsageService;
use Carbon\Carbon;

final class TherapistWhatsAppUsageService implements ITherapistWhatsAppUsageService
{
    public function __construct(
        private readonly IAuditLogRepository $auditLogRepository,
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
