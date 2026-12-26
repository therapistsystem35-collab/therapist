<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Shell;

use App\Core\Support\EncryptedId;
use App\Domains\Therapists\DTO\DailyBriefingData;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * POST /api/physio/daily-briefing: the daily briefing sheet.
 *
 * @mixin DailyBriefingData
 */
final class DailyBriefingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var DailyBriefingData $data */
        $data = $this->resource;

        return [
            'greeting' => $data->greeting,
            'date_label' => $data->dateLabel,
            'today_appointment_count' => $data->todayAppointmentCount,
            'today_appointments' => array_map(static fn ($row): array => [
                'time_label' => $row->timeLabel,
                'patient_name' => $row->patientName,
                'type_label' => $row->typeLabel,
                'status' => $row->status,
            ], $data->todayAppointments),
            'follow_ups' => array_map(static fn ($row): array => [
                'patient_name' => $row->patientName,
                'case_title' => $row->caseTitle,
                'days_since_last_session' => $row->daysSinceLastSession,
                'case_url' => $row->patientId > 0 && $row->caseId > 0
                    ? '/physio-dashboard/patients/case?'.http_build_query([
                        'patient_id' => EncryptedId::encode($row->patientId),
                        'case_id' => EncryptedId::encode($row->caseId),
                    ])
                    : null,
            ], $data->followUps),
            'follow_up_total' => $data->followUpTotal,
            'open_case_count' => $data->openCaseCount,
            'unread_notification_count' => $data->unreadNotificationCount,
            'upcoming_week_count' => $data->upcomingWeekCount,
            'missed_week_count' => $data->missedWeekCount,
            'insight_message' => $data->insightMessage,
            'month_revenue_formatted' => $data->monthRevenueFormatted,
            'month_expenses_formatted' => $data->monthExpensesFormatted,
            'month_net_formatted' => $data->monthNetFormatted,
            'urls' => [
                'appointments' => '/physio-dashboard/appointments',
                'patients' => '/physio-dashboard/patients',
                'notifications' => '/physio-dashboard/notifications',
                'analysis' => '/physio-dashboard/analysis',
                'income_statement' => '/physio-dashboard/income-statement',
            ],
        ];
    }
}
