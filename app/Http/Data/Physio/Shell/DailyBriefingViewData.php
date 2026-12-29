<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Shell;

use App\Domains\Therapists\DTO\DailyBriefingAppointmentRow;
use App\Domains\Therapists\DTO\DailyBriefingData;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** POST /api/physio/daily-briefing: the morning popup (opening it marks it seen today). */
#[MapOutputName(SnakeCaseMapper::class)]
final class DailyBriefingViewData extends Data
{
    /**
     * @param  list<BriefingAppointmentData>  $todayAppointments
     * @param  list<BriefingFollowUpData>  $followUps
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
        public BriefingUrlsData $urls,
    ) {}

    public static function forBriefing(DailyBriefingData $data): self
    {
        return new self(
            greeting: $data->greeting,
            dateLabel: $data->dateLabel,
            todayAppointmentCount: $data->todayAppointmentCount,
            todayAppointments: array_map(static fn (DailyBriefingAppointmentRow $row): BriefingAppointmentData => new BriefingAppointmentData(
                timeLabel: $row->timeLabel,
                patientName: $row->patientName,
                typeLabel: $row->typeLabel,
                status: $row->status,
            ), $data->todayAppointments),
            followUps: array_map(BriefingFollowUpData::forRow(...), $data->followUps),
            followUpTotal: $data->followUpTotal,
            openCaseCount: $data->openCaseCount,
            unreadNotificationCount: $data->unreadNotificationCount,
            upcomingWeekCount: $data->upcomingWeekCount,
            missedWeekCount: $data->missedWeekCount,
            insightMessage: $data->insightMessage,
            monthRevenueFormatted: $data->monthRevenueFormatted,
            monthExpensesFormatted: $data->monthExpensesFormatted,
            monthNetFormatted: $data->monthNetFormatted,
            urls: new BriefingUrlsData,
        );
    }
}
