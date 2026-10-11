<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Repositories;

use App\Domains\Analytics\Admin\DTO\AdminAnalyticsFilterData;
use App\Domains\Analytics\Admin\Interface\Repositories\IAdminAnalyticsRepository;
use App\Domains\Analytics\Admin\Services\AdminAnalyticsDefinitionsService;
use App\Domains\Appointments\Models\AppointmentSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class AdminAnalyticsRepository implements IAdminAnalyticsRepository
{
    public function __construct(
        private readonly AdminAnalyticsDefinitionsService $definitions,
    ) {}

    public function overview(AdminAnalyticsFilterData $filter): array
    {
        $activeTherapists = $this->definitions
            ->activeTherapists($filter->planId, $filter->therapistId)
            ->distinct()
            ->count('users.id');

        $payingTherapists = $this->definitions
            ->payingTherapists($filter->planId, $filter->therapistId)
            ->distinct()
            ->count('users.id');

        $activeTrials = $this->definitions
            ->trialTherapists($filter->planId, $filter->therapistId)
            ->distinct()
            ->count('users.id');

        $current = $this->eventWindow($filter, $filter->from, $filter->to, $payingTherapists);
        $previous = $filter->compare
            ? $this->eventWindow($filter, $filter->previousFrom, $filter->previousTo, $payingTherapists)
            : null;

        return [
            'current_state' => [
                'active_therapists' => (int) $activeTherapists,
                'paying_subscriptions' => (int) $payingTherapists,
                'active_trials' => (int) $activeTrials,
            ],
            'current' => $current,
            'previous' => $previous,
        ];
    }

    public function filterOptions(): array
    {
        $plans = DB::table('subscription_plans')
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(static fn (object $row): array => ['id' => (int) $row->id, 'name' => (string) $row->name])
            ->all();

        $therapists = DB::table('users')
            ->join('therapist_profiles', 'therapist_profiles.user_id', '=', 'users.id')
            ->where('users.role', 'therapist')
            ->whereNull('users.deleted_at')
            ->orderBy('users.first_name')
            ->orderBy('users.last_name')
            ->get(['users.id', 'users.first_name', 'users.last_name'])
            ->map(static fn (object $row): array => [
                'id' => (int) $row->id,
                'name' => trim((string) $row->first_name.' '.(string) $row->last_name),
            ])
            ->all();

        return ['plans' => $plans, 'therapists' => $therapists];
    }

    public function snapshotRows(CarbonImmutable $date): array
    {
        $fromLocal = $date->setTimezone(AdminAnalyticsDefinitionsService::PLATFORM_TIMEZONE)->startOfDay();
        $toLocal = $fromLocal->addDay();
        $from = $this->toStorageTime($fromLocal);
        $to = $this->toStorageTime($toLocal);

        $ranked = DB::query()
            ->fromSub($this->definitions->effectiveSubscriptions(), 'ranked_subscriptions')
            ->where('analytics_rank', 1);

        $therapists = DB::table('users')
            ->join('therapist_profiles', 'therapist_profiles.user_id', '=', 'users.id')
            ->leftJoinSub($ranked, 'effective_subscriptions', 'effective_subscriptions.therapist_id', '=', 'users.id')
            ->leftJoin('subscription_plans', 'subscription_plans.id', '=', 'effective_subscriptions.plan_id')
            ->where('users.role', 'therapist')
            ->whereNull('users.deleted_at')
            ->get([
                'users.id',
                'users.is_active',
                'therapist_profiles.subscription_ends_at',
                'effective_subscriptions.id as subscription_id',
                'effective_subscriptions.plan_id',
                'effective_subscriptions.status',
                'subscription_plans.is_free_trial',
            ]);

        $therapistIds = $therapists->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();

        if ($therapistIds === []) {
            return [];
        }

        $patients = DB::table('patients')
            ->join('users as patient_users', 'patient_users.id', '=', 'patients.user_id')
            ->whereIn('patients.therapist_id', $therapistIds)
            ->whereNull('patients.deleted_at')
            ->whereNull('patient_users.deleted_at')
            ->groupBy('patients.therapist_id')
            ->selectRaw('patients.therapist_id, COUNT(*) AS aggregate')
            ->pluck('aggregate', 'therapist_id');

        $appointments = DB::table('appointment_schedules')
            ->whereIn('therapist_id', $therapistIds)
            ->where('status', '!=', 'cancelled')
            ->where('date', '>=', $fromLocal->toDateString())
            ->where('date', '<', $toLocal->toDateString())
            ->groupBy('therapist_id')
            ->selectRaw('therapist_id, COUNT(*) AS aggregate')
            ->pluck('aggregate', 'therapist_id');

        $reminders = DB::table('audit_logs')
            ->join('appointment_schedules', function ($join): void {
                $join->on('appointment_schedules.id', '=', 'audit_logs.entity_id')
                    ->where('audit_logs.entity_type', AppointmentSchedule::class);
            })
            ->whereIn('appointment_schedules.therapist_id', $therapistIds)
            ->whereIn('audit_logs.action', ['reminder.sent', 'reminder.failed_final'])
            ->where('audit_logs.created_at', '>=', $from)
            ->where('audit_logs.created_at', '<', $to)
            ->groupBy('appointment_schedules.therapist_id')
            ->selectRaw("appointment_schedules.therapist_id, COUNT(*) FILTER (WHERE audit_logs.action = 'reminder.sent') AS sent, COUNT(*) FILTER (WHERE audit_logs.action = 'reminder.failed_final') AS failed")
            ->get()
            ->keyBy('therapist_id');

        $storage = DB::table('file_usage')
            ->whereIn('uploaded_by', $therapistIds)
            ->whereNotNull('uploaded_by')
            ->groupBy('uploaded_by')
            ->selectRaw('uploaded_by, COALESCE(SUM(file_size), 0) AS aggregate')
            ->pluck('aggregate', 'uploaded_by');

        $revenue = DB::table('payments')
            ->join('subscriptions', 'subscriptions.id', '=', 'payments.subscription_id')
            ->whereIn('subscriptions.therapist_id', $therapistIds)
            ->where('payments.status', 'paid')
            ->where('payments.paid_at', '>=', $from)
            ->where('payments.paid_at', '<', $to)
            ->groupBy('subscriptions.therapist_id', 'payments.currency')
            ->selectRaw('subscriptions.therapist_id, UPPER(payments.currency) AS currency, SUM(payments.amount) AS aggregate')
            ->get()
            ->groupBy('therapist_id');

        $demoSubscriptionIds = DB::table('payments')
            ->where('payment_provider', 'demo')
            ->whereIn('subscription_id', $therapists->pluck('subscription_id')->filter()->all())
            ->pluck('subscription_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->flip();

        return $therapists->map(function (object $row) use ($date, $patients, $appointments, $reminders, $storage, $revenue, $demoSubscriptionIds): array {
            $subscriptionValid = (string) ($row->status ?? '') === 'active'
                && $row->subscription_ends_at !== null
                && CarbonImmutable::parse((string) $row->subscription_ends_at)->isFuture();
            $active = (bool) $row->is_active && $subscriptionValid;
            $trial = $active && (bool) ($row->is_free_trial ?? false);
            $paying = $active
                && ! $trial
                && $row->subscription_id !== null
                && ! $demoSubscriptionIds->has((int) $row->subscription_id);
            $reminder = $reminders->get($row->id);
            $currencyTotals = collect($revenue->get($row->id, collect()))
                ->mapWithKeys(static fn (object $total): array => [(string) $total->currency => (string) $total->aggregate])
                ->all();

            return [
                'snapshot_date' => $date->toDateString(),
                'therapist_id' => (int) $row->id,
                'plan_id' => $row->plan_id !== null ? (int) $row->plan_id : null,
                'active' => $active,
                'paying' => $paying,
                'trial' => $trial,
                'patients' => (int) ($patients[$row->id] ?? 0),
                'appointments' => (int) ($appointments[$row->id] ?? 0),
                'reminders_sent' => (int) ($reminder->sent ?? 0),
                'reminders_failed' => (int) ($reminder->failed ?? 0),
                'storage_bytes' => (int) ($storage[$row->id] ?? 0),
                'revenue_by_currency' => json_encode($currencyTotals, JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ];
        })->all();
    }

    /** @return array<string, mixed> */
    private function eventWindow(
        AdminAnalyticsFilterData $filter,
        CarbonImmutable $from,
        CarbonImmutable $to,
        int $payingTherapists,
    ): array {
        $from = $this->toStorageTime($from);
        $to = $this->toStorageTime($to);

        $patients = $this->patientsQuery($filter);
        $patientsTotal = $filter->therapistId !== null
            ? (clone $patients)->count('patients.id')
            : (clone $patients)->distinct()->count('patients.user_id');

        $newPatients = (clone $patients)
            ->where('patients.created_at', '>=', $from)
            ->where('patients.created_at', '<', $to);
        $newPatientCount = $filter->therapistId !== null
            ? $newPatients->count('patients.id')
            : $newPatients->distinct()->count('patients.user_id');

        $localFrom = $from->setTimezone($filter->timezone);
        $localTo = $to->setTimezone($filter->timezone);
        $appointments = DB::table('appointment_schedules')
            ->where('status', '!=', 'cancelled')
            ->where('date', '>=', $localFrom->toDateString())
            ->where('date', '<', $localTo->toDateString());
        $this->definitions->scopeOwnedFact($appointments, 'appointment_schedules.therapist_id', $filter);

        $reminderBase = DB::table('audit_logs')
            ->join('appointment_schedules', function ($join): void {
                $join->on('appointment_schedules.id', '=', 'audit_logs.entity_id')
                    ->where('audit_logs.entity_type', AppointmentSchedule::class);
            })
            ->where('audit_logs.created_at', '>=', $from)
            ->where('audit_logs.created_at', '<', $to);
        $this->definitions->scopeOwnedFact($reminderBase, 'appointment_schedules.therapist_id', $filter);

        $reminderCounts = (clone $reminderBase)
            ->whereIn('audit_logs.action', ['reminder.sent', 'reminder.failed_final'])
            ->selectRaw("COUNT(*) FILTER (WHERE audit_logs.action = 'reminder.sent') AS sent, COUNT(*) FILTER (WHERE audit_logs.action = 'reminder.failed_final') AS failed")
            ->first();
        $sent = (int) ($reminderCounts->sent ?? 0);
        $failed = (int) ($reminderCounts->failed ?? 0);

        $revenueQuery = DB::table('payments')
            ->join('subscriptions', 'subscriptions.id', '=', 'payments.subscription_id')
            ->where('payments.status', 'paid')
            ->whereNotNull('payments.paid_at')
            ->where('payments.paid_at', '>=', $from)
            ->where('payments.paid_at', '<', $to);
        $this->definitions->scopeOwnedFact($revenueQuery, 'subscriptions.therapist_id', $filter);

        $revenue = (clone $revenueQuery)
            ->groupBy('payments.currency')
            ->orderBy('payments.currency')
            ->selectRaw('UPPER(payments.currency) AS currency, SUM(payments.amount) AS amount')
            ->get()
            ->map(static fn (object $row): array => [
                'currency' => (string) $row->currency,
                'amount' => (float) $row->amount,
            ])
            ->all();

        $refundQuery = DB::table('payments')
            ->join('subscriptions', 'subscriptions.id', '=', 'payments.subscription_id')
            ->where('payments.status', 'refunded')
            ->where('payments.updated_at', '>=', $from)
            ->where('payments.updated_at', '<', $to);
        $this->definitions->scopeOwnedFact($refundQuery, 'subscriptions.therapist_id', $filter);
        $refunds = $refundQuery
            ->groupBy('payments.currency')
            ->orderBy('payments.currency')
            ->selectRaw('UPPER(payments.currency) AS currency, SUM(payments.amount) AS amount')
            ->get()
            ->map(static fn (object $row): array => ['currency' => (string) $row->currency, 'amount' => (float) $row->amount])
            ->all();

        return [
            'patients' => (int) $patientsTotal,
            'new_patients' => (int) $newPatientCount,
            'appointments' => (int) $appointments->count(),
            'reminders_sent' => $sent,
            'reminders_failed' => $failed,
            'send_success_rate' => ($sent + $failed) > 0 ? round(($sent / ($sent + $failed)) * 100, 1) : null,
            'revenue' => $revenue,
            'refunds' => $refunds,
            'average_revenue' => array_map(static fn (array $total): array => [
                'currency' => $total['currency'],
                'amount' => $payingTherapists > 0 ? round($total['amount'] / $payingTherapists, 2) : 0.0,
            ], $revenue),
        ];
    }

    /**
     * Timestamps are stored as naive values in the app timezone (Eloquent and now() write them that way),
     * so window bounds must be bound in that same timezone. Binding UTC bounds shifts every window by the
     * UTC offset and drops records created in the last hours of the local day.
     */
    private function toStorageTime(CarbonImmutable $moment): CarbonImmutable
    {
        return $moment->setTimezone((string) config('app.timezone'));
    }

    private function patientsQuery(AdminAnalyticsFilterData $filter): Builder
    {
        $query = DB::table('patients')
            ->join('users as patient_users', 'patient_users.id', '=', 'patients.user_id')
            ->whereNull('patients.deleted_at')
            ->whereNull('patient_users.deleted_at');

        return $this->definitions->scopeOwnedFact($query, 'patients.therapist_id', $filter);
    }
}
