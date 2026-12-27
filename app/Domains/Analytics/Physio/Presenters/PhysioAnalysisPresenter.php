<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Physio\Presenters;

use App\Core\Export\ResolvesPeriodDateRange;
use App\Core\Support\EncryptedId;
use App\Domains\Analytics\Physio\DTO\AnalyticsFilterData;
use App\Domains\Analytics\Physio\Repositories\OnlineBookingAnalyticsRepository;
use App\Domains\Analytics\Physio\Services\AnalyticsService;
use App\Domains\Analytics\Physio\Support\AnalyticsUpgradeHints;
use App\Domains\Analytics\Physio\Support\PhysioAnalyticsMetricGate;
use App\Domains\Subscriptions\Services\FeatureAccessService;

/**
 * Analysis first-paint bag + chart series. Same gates as Analysis::buildDashboardBag
 * and Analysis::buildChartPayload, with patient and exercise ids encrypted for the SPA.
 */
final class PhysioAnalysisPresenter
{
    public function __construct(
        private readonly AnalyticsService $analytics,
        private readonly PhysioAnalyticsMetricGate $gate,
        private readonly FeatureAccessService $features,
        private readonly AnalyticsUpgradeHints $hints,
        private readonly OnlineBookingAnalyticsRepository $onlineBooking,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function show(int $therapistId, string $period, string $dateFrom, string $dateTo): array
    {
        $access = $therapistId === 0 ? [] : $this->gate->access($therapistId);

        return [
            'period' => $period,
            'dateFrom' => $dateFrom,
            'dateTo' => $dateTo,
            'access' => $access,
            'exports_enabled' => $therapistId !== 0 && $this->features->analyticsExportsEnabled($therapistId),
            'exports_upgrade_plan' => $this->hints->planGrantingAnalyticsExports(),
            'upgrade' => [
                'stat_cards' => $this->hints->planGrantingMetric(PhysioAnalyticsMetricGate::STAT_CARDS),
                'clinical_pain_change' => $this->hints->planGrantingMetric(PhysioAnalyticsMetricGate::CLINICAL_PAIN_CHANGE),
                'case_opened_closed' => $this->hints->planGrantingMetric(PhysioAnalyticsMetricGate::CASE_OPENED_CLOSED),
                'session_peak_hours' => $this->hints->planGrantingMetric(PhysioAnalyticsMetricGate::SESSION_PEAK_HOURS),
                'session_busiest_days' => $this->hints->planGrantingMetric(PhysioAnalyticsMetricGate::SESSION_BUSIEST_DAYS),
                'case_completion_rate' => $this->hints->planGrantingMetric(PhysioAnalyticsMetricGate::CASE_COMPLETION_RATE),
                'no_show_by_slot' => $this->hints->planGrantingMetric(PhysioAnalyticsMetricGate::NO_SHOW_BY_SLOT),
                'booking_lead_time' => $this->hints->planGrantingMetric(PhysioAnalyticsMetricGate::BOOKING_LEAD_TIME),
                'reminders_sent' => $this->hints->planGrantingMetric(PhysioAnalyticsMetricGate::REMINDERS_SENT),
            ],
            'dashboard' => $this->dashboard($therapistId, $period, $dateFrom, $dateTo, $access),
            'onlineBooking' => $therapistId === 0 ? null : $this->onlineBooking->summarize(
                $therapistId,
                ...ResolvesPeriodDateRange::resolve($period, $dateFrom, $dateTo),
            ),
            'charts' => $this->charts($therapistId, $period, $dateFrom, $dateTo, $access),
        ];
    }

    /**
     * @param  array<string, bool>  $access
     * @return array<string, mixed>
     */
    private function dashboard(int $therapistId, string $period, string $dateFrom, string $dateTo, array $access): array
    {
        if ($therapistId === 0) {
            return [
                'statCards' => null,
                'caseCompletionRate' => null,
                'clinicalPainChange' => null,
                'unbookedPatients' => null,
                'remindersSent' => null,
                'exerciseUsage' => null,
                'bodyAreas' => null,
                'keyInsight' => ['message' => ''],
            ];
        }

        [$from, $to] = ResolvesPeriodDateRange::resolve($period, $dateFrom, $dateTo);
        $pack = $this->analytics->getFirstPaintDashboard(new AnalyticsFilterData($therapistId, $from, $to));

        $unbooked = ($access[PhysioAnalyticsMetricGate::UNBOOKED_PATIENTS_LIST] ?? false)
            ? $pack['unbookedPatients']
            : null;
        $exercise = ($access[PhysioAnalyticsMetricGate::EXERCISE_USAGE] ?? false)
            ? $pack['exerciseUsage']
            : null;

        return [
            'statCards' => ($access[PhysioAnalyticsMetricGate::STAT_CARDS] ?? false) ? $pack['statCards'] : null,
            'caseCompletionRate' => ($access[PhysioAnalyticsMetricGate::CASE_COMPLETION_RATE] ?? false)
                ? $pack['caseCompletionRate']
                : null,
            'clinicalPainChange' => ($access[PhysioAnalyticsMetricGate::CLINICAL_PAIN_CHANGE] ?? false)
                ? $pack['clinicalPainChange']
                : null,
            'unbookedPatients' => $this->encryptPatients($unbooked),
            'remindersSent' => ($access[PhysioAnalyticsMetricGate::REMINDERS_SENT] ?? false)
                ? $pack['remindersSent']
                : null,
            'exerciseUsage' => $this->encryptExercises($exercise),
            'bodyAreas' => ($access[PhysioAnalyticsMetricGate::CASE_BODY_AREAS] ?? false)
                ? $pack['bodyAreas']
                : null,
            'keyInsight' => $this->gate->allowsKeyInsight($therapistId, $access)
                ? $pack['keyInsight']
                : [],
        ];
    }

    /**
     * @param  array<string, bool>  $access
     * @return array<string, mixed>
     */
    private function charts(int $therapistId, string $period, string $dateFrom, string $dateTo, array $access): array
    {
        if ($therapistId === 0) {
            $empty = ['has_data' => false];

            return [
                'appointmentActivity' => $empty,
                'appointmentsByStatus' => $empty,
                'casesOpenedVsClosed' => $empty,
                'peakHours' => $empty,
                'dayPeakHours' => $empty,
                'busiestDays' => $empty,
                'remindersSent' => $empty,
                'noShowBySlot' => $empty,
                'bookingLeadTime' => $empty,
                'locked' => [
                    'casesOpenedVsClosed' => true,
                    'peakHours' => true,
                    'dayPeakHours' => true,
                    'busiestDays' => true,
                    'remindersSent' => true,
                    'noShowBySlot' => true,
                    'bookingLeadTime' => true,
                ],
            ];
        }

        [$from, $to] = ResolvesPeriodDateRange::resolve($period, $dateFrom, $dateTo);
        $filter = new AnalyticsFilterData($therapistId, $from, $to);

        $cases = ($access[PhysioAnalyticsMetricGate::CASE_OPENED_CLOSED] ?? false)
            ? $this->analytics->getCasesOpenedVsClosed($filter)
            : null;
        $peak = ($access[PhysioAnalyticsMetricGate::SESSION_PEAK_HOURS] ?? false)
            ? $this->analytics->getPeakHours($filter)
            : null;
        $dayPeak = ($access[PhysioAnalyticsMetricGate::SESSION_PEAK_HOURS] ?? false)
            ? $this->analytics->getDayPeakHours($filter)
            : null;
        $busiest = ($access[PhysioAnalyticsMetricGate::SESSION_BUSIEST_DAYS] ?? false)
            ? $this->analytics->getBusiestDays($filter)
            : null;
        $reminders = ($access[PhysioAnalyticsMetricGate::REMINDERS_SENT] ?? false)
            ? $this->analytics->getRemindersSentSeries($filter)
            : null;
        $noShow = ($access[PhysioAnalyticsMetricGate::NO_SHOW_BY_SLOT] ?? false)
            ? $this->analytics->getNoShowBySlot($filter)
            : null;
        $lead = ($access[PhysioAnalyticsMetricGate::BOOKING_LEAD_TIME] ?? false)
            ? $this->analytics->getBookingLeadTime($filter)
            : null;

        return [
            'appointmentActivity' => $this->analytics->getMorningAppointmentActivity($filter),
            'appointmentsByStatus' => $this->analytics->getAppointmentsByStatus($filter),
            'casesOpenedVsClosed' => $cases ?? ['has_data' => false],
            'peakHours' => $peak ?? ['has_data' => false],
            'dayPeakHours' => $dayPeak ?? ['has_data' => false],
            'busiestDays' => $busiest ?? ['has_data' => false],
            'remindersSent' => $reminders ?? ['has_data' => false],
            'noShowBySlot' => $noShow ?? ['has_data' => false],
            'bookingLeadTime' => $lead ?? ['has_data' => false],
            'locked' => [
                'casesOpenedVsClosed' => $cases === null,
                'peakHours' => $peak === null,
                'dayPeakHours' => $dayPeak === null,
                'busiestDays' => $busiest === null,
                'remindersSent' => $reminders === null,
                'noShowBySlot' => $noShow === null,
                'bookingLeadTime' => $lead === null,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>|null  $list
     * @return array<string, mixed>|null
     */
    private function encryptPatients(?array $list): ?array
    {
        if ($list === null) {
            return null;
        }

        $patients = [];

        foreach ($list['patients'] ?? [] as $row) {
            if (! is_array($row)) {
                continue;
            }

            if (isset($row['patient_id'])) {
                $row['patient_id'] = EncryptedId::encode((int) $row['patient_id']);
            }

            $patients[] = $row;
        }

        $list['patients'] = $patients;

        return $list;
    }

    /**
     * @param  array<string, mixed>|null  $usage
     * @return array<string, mixed>|null
     */
    private function encryptExercises(?array $usage): ?array
    {
        if ($usage === null) {
            return null;
        }

        $rows = [];

        foreach ($usage['rows'] ?? [] as $row) {
            if (! is_array($row)) {
                continue;
            }

            if (isset($row['exercise_id'])) {
                $row['exercise_id'] = EncryptedId::encode((int) $row['exercise_id']);
            }

            $rows[] = $row;
        }

        $usage['rows'] = $rows;

        return $usage;
    }
}
