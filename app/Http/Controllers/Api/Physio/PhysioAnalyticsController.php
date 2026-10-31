<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Export\ResolvesPeriodDateRange;
use App\Domains\Analytics\Physio\DTO\AnalyticsFilterData;
use App\Domains\Analytics\Physio\Services\AnalyticsService;
use App\Domains\Analytics\Physio\Support\PhysioAnalyticsMetricGate;
use App\Domains\Patients\Models\Patient;
use App\Domains\Subscriptions\Services\FeatureAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class PhysioAnalyticsController extends Controller
{
    public function summary(
        Request $request,
        AnalyticsService $analytics,
        PhysioAnalyticsMetricGate $metricGate,
        FeatureAccessService $features,
    ): JsonResponse {
        Gate::authorize('viewAny', Patient::class);

        $therapistId = (int) $request->user()?->getAuthIdentifier();
        abort_if($therapistId === 0, 403);

        [$period, $dateFrom, $dateTo, $filter] = $this->resolveFilter($request, $therapistId);
        $access = $metricGate->access($therapistId);
        $pack = $analytics->getFirstPaintDashboard($filter);

        return response()->json([
            'data' => [
                'period' => $period,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'from' => $filter->from->toDateString(),
                'to' => $filter->to->toDateString(),
                'metric_access' => $access,
                'exports_enabled' => $features->analyticsExportsEnabled($therapistId),
                'document_exports_enabled' => $features->documentExportsEnabled($therapistId),
                'stat_cards' => ($access[PhysioAnalyticsMetricGate::STAT_CARDS] ?? false) ? $pack['statCards'] : null,
                'case_completion_rate' => ($access[PhysioAnalyticsMetricGate::CASE_COMPLETION_RATE] ?? false)
                    ? $pack['caseCompletionRate']
                    : null,
                'clinical_pain_change' => ($access[PhysioAnalyticsMetricGate::CLINICAL_PAIN_CHANGE] ?? false)
                    ? $pack['clinicalPainChange']
                    : null,
                'unbooked_patients' => ($access[PhysioAnalyticsMetricGate::UNBOOKED_PATIENTS_LIST] ?? false)
                    ? $pack['unbookedPatients']
                    : null,
                'reminders_sent' => ($access[PhysioAnalyticsMetricGate::REMINDERS_SENT] ?? false)
                    ? $pack['remindersSent']
                    : null,
                'exercise_usage' => ($access[PhysioAnalyticsMetricGate::EXERCISE_USAGE] ?? false)
                    ? $pack['exerciseUsage']
                    : null,
                'body_areas' => ($access[PhysioAnalyticsMetricGate::CASE_BODY_AREAS] ?? false)
                    ? $pack['bodyAreas']
                    : null,
                'key_insight' => $metricGate->allowsKeyInsight($therapistId, $access)
                    ? $pack['keyInsight']
                    : [],
            ],
        ]);
    }

    public function charts(
        Request $request,
        AnalyticsService $analytics,
        PhysioAnalyticsMetricGate $metricGate,
    ): JsonResponse {
        Gate::authorize('viewAny', Patient::class);

        $therapistId = (int) $request->user()?->getAuthIdentifier();
        abort_if($therapistId === 0, 403);

        [$period, $dateFrom, $dateTo, $filter] = $this->resolveFilter($request, $therapistId);
        $access = $metricGate->access($therapistId);

        $appointmentsByStatus = $analytics->getAppointmentsByStatus($filter);
        $casesOpenedVsClosed = ($access[PhysioAnalyticsMetricGate::CASE_OPENED_CLOSED] ?? false)
            ? $analytics->getCasesOpenedVsClosed($filter)
            : null;
        $peakHours = ($access[PhysioAnalyticsMetricGate::SESSION_PEAK_HOURS] ?? false)
            ? $analytics->getPeakHours($filter)
            : null;
        $busiestDays = ($access[PhysioAnalyticsMetricGate::SESSION_BUSIEST_DAYS] ?? false)
            ? $analytics->getBusiestDays($filter)
            : null;
        $remindersSent = ($access[PhysioAnalyticsMetricGate::REMINDERS_SENT] ?? false)
            ? $analytics->getRemindersSentSeries($filter)
            : null;
        $noShowBySlot = ($access[PhysioAnalyticsMetricGate::NO_SHOW_BY_SLOT] ?? false)
            ? $analytics->getNoShowBySlot($filter)
            : null;
        $bookingLeadTime = ($access[PhysioAnalyticsMetricGate::BOOKING_LEAD_TIME] ?? false)
            ? $analytics->getBookingLeadTime($filter)
            : null;

        $empty = ['has_data' => false];

        return response()->json([
            'data' => [
                'period' => $period,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'appointments_by_status' => $appointmentsByStatus,
                'cases_opened_vs_closed' => $casesOpenedVsClosed ?? $empty,
                'peak_hours' => $peakHours ?? $empty,
                'busiest_days' => $busiestDays ?? $empty,
                'reminders_sent' => $remindersSent ?? $empty,
                'no_show_by_slot' => $noShowBySlot ?? $empty,
                'booking_lead_time' => $bookingLeadTime ?? $empty,
                'locked' => [
                    'cases_opened_vs_closed' => ! ($access[PhysioAnalyticsMetricGate::CASE_OPENED_CLOSED] ?? false),
                    'peak_hours' => ! ($access[PhysioAnalyticsMetricGate::SESSION_PEAK_HOURS] ?? false),
                    'busiest_days' => ! ($access[PhysioAnalyticsMetricGate::SESSION_BUSIEST_DAYS] ?? false),
                    'reminders_sent' => ! ($access[PhysioAnalyticsMetricGate::REMINDERS_SENT] ?? false),
                    'no_show_by_slot' => ! ($access[PhysioAnalyticsMetricGate::NO_SHOW_BY_SLOT] ?? false),
                    'booking_lead_time' => ! ($access[PhysioAnalyticsMetricGate::BOOKING_LEAD_TIME] ?? false),
                ],
            ],
        ]);
    }

    /**
     * @return array{0: string, 1: string, 2: string, 3: AnalyticsFilterData}
     */
    private function resolveFilter(Request $request, int $therapistId): array
    {
        $validated = $request->validate([
            'period' => ['sometimes', 'string', Rule::in(['weekly', 'monthly', 'yearly'])],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
        ]);

        $period = (string) ($validated['period'] ?? 'monthly');
        $dateFrom = (string) ($validated['date_from'] ?? '');
        $dateTo = (string) ($validated['date_to'] ?? '');
        [$from, $to] = ResolvesPeriodDateRange::resolve($period, $dateFrom, $dateTo);

        return [$period, $dateFrom, $dateTo, new AnalyticsFilterData($therapistId, $from, $to)];
    }
}
