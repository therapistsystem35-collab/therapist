<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Services;

use App\Core\Audit\Repositories\AuditLogRepository;
use App\Core\Export\ResolvesPeriodDateRange;
use App\Domains\Analytics\Admin\DTO\TherapistWhatsAppUsageDTO;
use Carbon\Carbon;

/**
 * Admin analytics read-model over WhatsApp-related audit events.
 * Lives with Admin analytics (date-range presets), not in the audit sink domain.
 */
final class TherapistWhatsAppUsageService
{
    public function __construct(
        private readonly AuditLogRepository $auditLogRepository,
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

        [$from, $to] = $this->resolveLegacyRange($period, $fromInput, $toInput);

        $counts = $this->auditLogRepository->whatsAppUsageCounts($therapistUserId, $from, $to);

        return new TherapistWhatsAppUsageDTO(
            activation: $counts['activation'],
            reminders: $counts['reminders'],
            total: $counts['activation'] + $counts['reminders'],
            periodLabel: $this->periodLabel($period, $from, $to, $isCustom),
        );
    }

    /** @return array{Carbon, Carbon} */
    private function resolveLegacyRange(string $period, string $dateFrom, string $dateTo): array
    {
        if ($dateFrom !== '' && $dateTo !== '') {
            return [Carbon::parse($dateFrom)->startOfDay(), Carbon::parse($dateTo)->endOfDay()];
        }

        $now = Carbon::now();

        return match ($period) {
            'daily' => [$now->copy()->startOfDay(), $now->copy()->endOfDay()],
            'weekly' => ResolvesPeriodDateRange::currentWeek($now),
            'yearly' => [$now->copy()->startOfYear(), $now->copy()->endOfYear()],
            default => [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()],
        };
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
