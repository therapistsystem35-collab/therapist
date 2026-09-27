<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Actions;

use App\Core\Export\ResolvesPeriodDateRange;
use App\Domains\Analytics\Physio\DTO\AnalyticsFilterData;
use App\Domains\Analytics\Physio\Services\AnalyticsService;
use App\Domains\Analytics\Physio\Support\PhysioAnalyticsMetricGate;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Repositories\AppointmentRepository;
use App\Domains\Appointments\Support\TherapistTimezone;
use App\Domains\Finance\Repositories\TransactionRepository;
use App\Domains\Finance\Support\CurrencyHelper;
use App\Domains\Notifications\Services\NotificationService;
use App\Domains\Patients\DTO\Patient\PendingFollowUpData;
use App\Domains\Patients\Repositories\PatientCaseMetricsRepository;
use App\Domains\Patients\Services\PhysioPatientListService;
use App\Domains\Therapists\DTO\DailyBriefingAppointmentRow;
use App\Domains\Therapists\DTO\DailyBriefingData;
use App\Domains\Therapists\DTO\DailyBriefingFollowUpRow;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use InvalidArgumentException;

final class GetDailyBriefingAction
{
    private const APPOINTMENT_PREVIEW_LIMIT = 3;

    private const FOLLOW_UP_PREVIEW_LIMIT = 5;

    public function __construct(
        private readonly AppointmentRepository $appointmentRepository,
        private readonly PatientCaseMetricsRepository $patientRepository,
        private readonly PhysioPatientListService $patientListService,
        private readonly NotificationService $notificationService,
        private readonly AnalyticsService $analyticsService,
        private readonly TransactionRepository $transactionRepository,
        private readonly PhysioAnalyticsMetricGate $metricGate,
    ) {}

    public function execute(User $therapist): DailyBriefingData
    {
        if (! $therapist->isPhysioTherapist()) {
            throw new InvalidArgumentException('Daily briefing is only available for physiotherapists.');
        }

        $therapistId = (int) $therapist->id;
        $now = Carbon::now(config('app.timezone'));
        $today = $now->toDateString();
        [$weekFrom, $weekTo] = ResolvesPeriodDateRange::currentWeek($now);
        $weekStart = $weekFrom->toDateString();
        $weekEnd = $weekTo->toDateString();
        $monthStart = $now->copy()->startOfMonth()->startOfDay();
        $monthEnd = $now->copy()->endOfMonth()->endOfDay();

        $todayAppointments = $this->appointmentRepository->getForDate($therapistId, $today);
        $appointmentRows = $todayAppointments
            ->take(self::APPOINTMENT_PREVIEW_LIMIT)
            ->map(fn (AppointmentSchedule $appointment): DailyBriefingAppointmentRow => $this->mapAppointment($appointment))
            ->values()
            ->all();

        // Same bound as dashboard (limit 6, preview 5) for parity.
        $followUpFetch = $this->patientRepository->findPendingFollowUpsForTherapist($therapistId, 6);
        $followUpTotal = $followUpFetch->count();
        $followUpRows = $followUpFetch
            ->take(self::FOLLOW_UP_PREVIEW_LIMIT)
            ->map(fn (PendingFollowUpData $row): DailyBriefingFollowUpRow => new DailyBriefingFollowUpRow(
                patientName: $row->patientName,
                caseTitle: $row->caseTitle,
                daysSinceLastSession: $row->daysSinceLastSession,
                patientId: $row->patientId,
                caseId: $row->caseId,
            ))
            ->values()
            ->all();

        $upcomingWeekCount = $this->appointmentRepository->countForRange(
            therapistId: $therapistId,
            start: $today,
            end: $weekEnd,
            status: AppointmentStatus::Scheduled->value,
        );

        $missedWeekCount = $this->appointmentRepository->countByStatusForWeek(
            therapistId: $therapistId,
            status: AppointmentStatus::Missed,
            start: $weekStart,
            end: $weekEnd,
        );

        // Same entitlement as the Analysis page insight: plans without the
        // underlying metrics get no insight (the modal omits the section).
        $insightMessage = '';
        if ($this->metricGate->allowsKeyInsight($therapistId)) {
            $insight = $this->analyticsService->getKeyInsight(new AnalyticsFilterData(
                therapistId: $therapistId,
                from: $weekFrom->copy()->startOfDay(),
                to: $weekTo->copy()->endOfDay(),
            ));
            $insightMessage = trim((string) ($insight['message'] ?? ''));
            if ($insightMessage === '') {
                $insightMessage = 'No notable trends for this week yet.';
            }
        }

        $profile = $therapist->therapistProfile;
        $currency = $profile?->currency ?? 'USD';
        $lbpRate = (float) ($profile?->lbp_rate ?? 90000.0);
        $totals = $this->transactionRepository->cachedStatCardTotals($therapistId, $monthStart, $monthEnd);

        return new DailyBriefingData(
            greeting: $this->greetingFor($therapist),
            dateLabel: $now->format('l, M j'),
            todayAppointmentCount: $todayAppointments->count(),
            todayAppointments: $appointmentRows,
            followUps: $followUpRows,
            followUpTotal: $followUpTotal,
            openCaseCount: $this->patientListService->countOpenCasesForTherapist($therapistId),
            unreadNotificationCount: $this->notificationService->unreadCount($therapistId),
            upcomingWeekCount: $upcomingWeekCount,
            missedWeekCount: $missedWeekCount,
            insightMessage: $insightMessage,
            monthRevenueFormatted: CurrencyHelper::formatStorageAmount(
                (float) $totals['totalRevenue'],
                $currency,
                $lbpRate,
            ),
            monthExpensesFormatted: CurrencyHelper::formatStorageAmount(
                (float) $totals['totalExpenses'],
                $currency,
                $lbpRate,
            ),
            monthNetFormatted: CurrencyHelper::formatStorageAmount(
                (float) $totals['netProfit'],
                $currency,
                $lbpRate,
            ),
            monthRevenue: (float) $totals['totalRevenue'],
            monthExpenses: (float) $totals['totalExpenses'],
            monthNet: (float) $totals['netProfit'],
        );
    }

    private function greetingFor(User $therapist): string
    {
        $lastName = trim((string) ($therapist->last_name ?? ''));

        if ($lastName !== '') {
            return "Welcome back, Dr. {$lastName}.";
        }

        $fullName = trim($therapist?->fullName() ?? '');

        if ($fullName !== '') {
            return "Welcome back, {$fullName}.";
        }

        return 'Welcome back.';
    }

    private function mapAppointment(AppointmentSchedule $appointment): DailyBriefingAppointmentRow
    {
        $timeLabel = TherapistTimezone::formatClock24($appointment);

        $patientFullName = $appointment->patient?->fullName() ?? '';
        $patientName = $patientFullName !== ''
            ? $patientFullName
            : (filled($appointment->guest_patient_name) ? (string) $appointment->guest_patient_name : 'Guest patient');

        $type = $appointment->type;
        $typeLabel = $type instanceof AppointmentType ? $type->label() : 'Appointment';

        $status = $appointment->status instanceof AppointmentStatus
            ? $appointment->status->value
            : (string) $appointment->status;

        return new DailyBriefingAppointmentRow(
            timeLabel: $timeLabel,
            patientName: $patientName,
            typeLabel: $typeLabel,
            status: $status,
        );
    }
}
