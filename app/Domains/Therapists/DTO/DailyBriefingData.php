<?php

declare(strict_types=1);

namespace App\Domains\Therapists\DTO;

final readonly class DailyBriefingData
{
    /**
     * @param  list<DailyBriefingAppointmentRow>  $todayAppointments
     * @param  list<DailyBriefingFollowUpRow>  $followUps
     */
    public function __construct(
        public string $greeting,
        public string $dateLabel,
        public int $todayAppointmentCount,
        public array $todayAppointments,
        public array $followUps,
        public int $followUpTotal,
        public int $openCaseCount,
        public int $unreadNotificationCount,
        public int $upcomingWeekCount,
        public int $missedWeekCount,
        public string $insightMessage,
        public string $monthRevenueFormatted,
        public string $monthExpensesFormatted,
        public string $monthNetFormatted,
        public float $monthRevenue,
        public float $monthExpenses,
        public float $monthNet,
    ) {}
}
