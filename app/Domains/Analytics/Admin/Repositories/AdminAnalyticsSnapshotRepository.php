<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Repositories;

use App\Core\Analytics\DTO\AnalyticsPeriod;
use App\Core\Audit\Enums\AuditAction;
use App\Domains\Analytics\Admin\Support\AdminAnalyticsDefinitions as Rules;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Automation\Models\OutboundMessage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class AdminAnalyticsSnapshotRepository
{
    /** Columns measured at a point in time: they cannot be backfilled. */
    private const array STATE_COLUMNS = [
        'plan_id', 'active', 'paying', 'trial', 'complimentary', 'in_grace', 'expiring_7', 'expiring_30',
        'patients', 'storage_bytes', 'state_captured',
    ];

    /** Columns that can be recomputed from source rows for any past day. */
    private const array EVENT_COLUMNS = [
        'appointments', 'reminders_sent', 'reminders_failed', 'revenue_by_currency', 'cancelled', 'seen',
        'new_patients', 'cases_opened', 'sessions_confirmed', 'sessions_auto', 'sessions_missed', 'sessions_cancelled',
        'wa_sent', 'wa_delivered', 'wa_failed', 'wa_by_template', 'ai_requests', 'ai_failed', 'ai_tokens',
    ];

    public function __construct(
        private readonly AdminTherapistFactsRepository $facts,
    ) {}

    /**
     * One row per therapist for the Beirut day of $date. State columns are
     * evaluated at the end of that day. With $eventsOnly, state is skipped
     * (history cannot be reconstructed) and the row is marked state_captured = false.
     *
     * @return list<array<string, mixed>>
     */
    public function buildRows(CarbonImmutable $date, bool $eventsOnly = false): array
    {
        $day = $date->setTimezone(Rules::PLATFORM_TIMEZONE)->startOfDay();
        $next = CarbonImmutable::createFromFormat('!Y-m-d', $day->addDay()->toDateString(), Rules::PLATFORM_TIMEZONE);
        $dateString = $day->toDateString();
        $nextDateString = $next->toDateString();

        // Timestamp columns hold wall-clock time in the storage zone.
        $storageZone = (string) config('app.timezone');
        $from = $day->setTimezone($storageZone);
        $to = $next->setTimezone($storageZone);

        $query = $this->facts->stateQuery()->select(['users.id', 'ps.plan_id']);

        if (! $eventsOnly) {
            // State is evaluated at the end of the snapshot day, not when the job runs (T2).
            $flags = $this->facts->flags($next);
            $query->selectRaw("({$flags['subscribed']}) AS active")
                ->selectRaw("({$flags['paying']}) AS paying")
                ->selectRaw("({$flags['trial']}) AS trial")
                ->selectRaw("({$flags['complimentary']}) AS complimentary")
                ->selectRaw("({$flags['in_grace']}) AS in_grace")
                ->selectRaw("({$flags['expiring_7']}) AS expiring_7")
                ->selectRaw("({$flags['expiring_30']}) AS expiring_30");
        }

        $therapists = $query->get();

        if ($therapists->isEmpty()) {
            return [];
        }

        $ids = $therapists->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();

        $patientsTotal = $eventsOnly ? collect() : DB::table('patients')
            ->join('users as patient_users', 'patient_users.id', '=', 'patients.user_id')
            ->whereIn('patients.therapist_id', $ids)
            ->whereNull('patients.deleted_at')
            ->whereNull('patient_users.deleted_at')
            ->groupBy('patients.therapist_id')
            ->selectRaw('patients.therapist_id, COUNT(*) AS aggregate')
            ->pluck('aggregate', 'therapist_id');

        $storage = $eventsOnly ? collect() : DB::table('file_usage')
            ->whereIn('uploaded_by', $ids)
            ->groupBy('uploaded_by')
            ->selectRaw('uploaded_by, COALESCE(SUM(file_size), 0) AS aggregate')
            ->pluck('aggregate', 'uploaded_by');

        $newPatients = DB::table('patients')
            ->whereIn('therapist_id', $ids)
            ->whereNull('deleted_at')
            ->where('created_at', '>=', $from)
            ->where('created_at', '<', $to)
            ->groupBy('therapist_id')
            ->selectRaw('therapist_id, COUNT(*) AS aggregate')
            ->pluck('aggregate', 'therapist_id');

        $cases = DB::table('injuries')
            ->whereIn('therapist_id', $ids)
            ->where('created_at', '>=', $from)
            ->where('created_at', '<', $to)
            ->groupBy('therapist_id')
            ->selectRaw('therapist_id, COUNT(*) AS aggregate')
            ->pluck('aggregate', 'therapist_id');

        $confirmed = Rules::SOURCE_CONFIRMED;
        $appointments = DB::table('appointment_schedules')
            ->leftJoinLateral($this->facts->completionSource(), 'completion')
            ->whereIn('appointment_schedules.therapist_id', $ids)
            ->where('appointment_schedules.date', '>=', $dateString)
            ->where('appointment_schedules.date', '<', $nextDateString)
            ->groupBy('appointment_schedules.therapist_id')
            ->selectRaw('appointment_schedules.therapist_id')
            ->selectRaw("COUNT(*) FILTER (WHERE appointment_schedules.status != 'cancelled') AS booked")
            ->selectRaw("COUNT(*) FILTER (WHERE appointment_schedules.status = 'completed' AND completion.source = '{$confirmed}') AS confirmed")
            ->selectRaw("COUNT(*) FILTER (WHERE appointment_schedules.status = 'completed' AND (completion.source IS NULL OR completion.source <> '{$confirmed}')) AS auto")
            ->selectRaw("COUNT(*) FILTER (WHERE appointment_schedules.status = 'missed') AS missed")
            ->selectRaw("COUNT(*) FILTER (WHERE appointment_schedules.status = 'cancelled') AS cancelled")
            ->get()
            ->keyBy('therapist_id');

        $reminders = DB::table('audit_logs')
            ->join('appointment_schedules', function ($join): void {
                $join->on('appointment_schedules.id', '=', 'audit_logs.entity_id')
                    ->where('audit_logs.entity_type', AppointmentSchedule::class);
            })
            ->whereIn('appointment_schedules.therapist_id', $ids)
            ->whereIn('audit_logs.action', [AuditAction::ReminderSent, AuditAction::ReminderFailedFinal])
            ->where('audit_logs.created_at', '>=', $from)
            ->where('audit_logs.created_at', '<', $to)
            ->groupBy('appointment_schedules.therapist_id')
            ->selectRaw('appointment_schedules.therapist_id, COUNT(*) FILTER (WHERE audit_logs.action = ?) AS sent, COUNT(*) FILTER (WHERE audit_logs.action = ?) AS failed', [AuditAction::ReminderSent->value, AuditAction::ReminderFailedFinal->value])
            ->get()
            ->keyBy('therapist_id');

        $revenue = DB::table('payments')
            ->join('subscriptions', 'subscriptions.id', '=', 'payments.subscription_id')
            ->whereIn('subscriptions.therapist_id', $ids)
            ->where('payments.status', 'paid')
            ->where(static fn ($query) => $query->whereNull('payments.payment_provider')->orWhere('payments.payment_provider', '!=', 'demo'))
            ->where('payments.paid_at', '>=', $from)
            ->where('payments.paid_at', '<', $to)
            ->groupBy('subscriptions.therapist_id', 'payments.currency')
            ->selectRaw('subscriptions.therapist_id, UPPER(payments.currency) AS currency, SUM(payments.amount) AS aggregate')
            ->get()
            ->groupBy('therapist_id');

        $cancelled = DB::table('subscriptions')
            ->whereIn('therapist_id', $ids)
            ->where('status', 'cancelled')
            ->whereRaw('COALESCE(cancelled_at, updated_at) >= ?', [$from])
            ->whereRaw('COALESCE(cancelled_at, updated_at) < ?', [$to])
            ->distinct()
            ->pluck('therapist_id')
            ->flip();

        $seen = DB::table('user_daily_activity')
            ->whereIn('user_id', $ids)
            ->where('activity_date', $dateString)
            ->pluck('user_id')
            ->flip();

        $messages = DB::table('outbound_messages')
            ->whereIn('therapist_id', $ids)
            ->where('template_key', '!=', OutboundMessage::TEMPLATE_AUTO_REPLY)
            ->where('created_at', '>=', $from)
            ->where('created_at', '<', $to)
            ->groupBy('therapist_id', 'template_key')
            ->selectRaw('therapist_id, template_key')
            ->selectRaw('COUNT(*) FILTER (WHERE sent_at IS NOT NULL) AS sent')
            ->selectRaw('COUNT(*) FILTER (WHERE delivered_at IS NOT NULL) AS delivered')
            ->selectRaw('COUNT(*) FILTER (WHERE failed_at IS NOT NULL) AS failed')
            ->get()
            ->groupBy('therapist_id');

        $ai = DB::table('case_agent_brief_requests')
            ->whereIn('therapist_id', $ids)
            ->where('created_at', '>=', $from)
            ->where('created_at', '<', $to)
            ->groupBy('therapist_id')
            ->selectRaw('therapist_id, COUNT(*) AS requests, COUNT(*) FILTER (WHERE status = \'failed\') AS failed, COALESCE(SUM(total_tokens), 0) AS tokens')
            ->get()
            ->keyBy('therapist_id');

        return $therapists->map(function (object $row) use (
            $eventsOnly, $dateString, $patientsTotal, $storage, $newPatients, $cases, $appointments, $reminders,
            $revenue, $cancelled, $seen, $messages, $ai,
        ): array {
            $id = (int) $row->id;
            $appointment = $appointments->get($id);
            $reminder = $reminders->get($id);
            $totals = collect($revenue->get($id, collect()))
                ->mapWithKeys(static fn (object $total): array => [(string) $total->currency => (string) $total->aggregate])
                ->all();
            $templates = collect($messages->get($id, collect()));
            $aiRow = $ai->get($id);

            $data = [
                'snapshot_date' => $dateString,
                'therapist_id' => $id,
                'appointments' => (int) ($appointment->booked ?? 0),
                'reminders_sent' => (int) ($reminder->sent ?? 0),
                'reminders_failed' => (int) ($reminder->failed ?? 0),
                'revenue_by_currency' => json_encode($totals, JSON_THROW_ON_ERROR),
                'cancelled' => $cancelled->has($id),
                'seen' => $seen->has($id),
                'new_patients' => (int) ($newPatients[$id] ?? 0),
                'cases_opened' => (int) ($cases[$id] ?? 0),
                'sessions_confirmed' => (int) ($appointment->confirmed ?? 0),
                'sessions_auto' => (int) ($appointment->auto ?? 0),
                'sessions_missed' => (int) ($appointment->missed ?? 0),
                'sessions_cancelled' => (int) ($appointment->cancelled ?? 0),
                'wa_sent' => (int) $templates->sum('sent'),
                'wa_delivered' => (int) $templates->sum('delivered'),
                'wa_failed' => (int) $templates->sum('failed'),
                'wa_by_template' => json_encode($templates->mapWithKeys(static fn (object $t): array => [
                    (string) $t->template_key => ['sent' => (int) $t->sent, 'delivered' => (int) $t->delivered, 'failed' => (int) $t->failed],
                ])->all() ?: new \stdClass, JSON_THROW_ON_ERROR),
                'ai_requests' => (int) ($aiRow->requests ?? 0),
                'ai_failed' => (int) ($aiRow->failed ?? 0),
                'ai_tokens' => (int) ($aiRow->tokens ?? 0),
                'created_at' => now(),
                'updated_at' => now(),
            ];

            if (! $eventsOnly) {
                $data += [
                    'plan_id' => $row->plan_id !== null ? (int) $row->plan_id : null,
                    'active' => (bool) $row->active,
                    'paying' => (bool) $row->paying,
                    'trial' => (bool) $row->trial,
                    'complimentary' => (bool) $row->complimentary,
                    'in_grace' => (bool) $row->in_grace,
                    'expiring_7' => (bool) $row->expiring_7,
                    'expiring_30' => (bool) $row->expiring_30,
                    'patients' => (int) ($patientsTotal[$id] ?? 0),
                    'storage_bytes' => (int) ($storage[$id] ?? 0),
                    'state_captured' => true,
                ];
            }

            return $data;
        })->all();
    }

    /** @param  list<array<string, mixed>>  $rows */
    public function upsert(array $rows, bool $eventsOnly = false): int
    {
        if ($rows === []) {
            return 0;
        }

        $update = $eventsOnly
            ? [...self::EVENT_COLUMNS, 'updated_at']
            : [...self::STATE_COLUMNS, ...self::EVENT_COLUMNS, 'updated_at'];

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('admin_analytics_daily_snapshots')->upsert($chunk, ['snapshot_date', 'therapist_id'], $update);
        }

        return count($rows);
    }

    /**
     * Sum of state flags on one day, or null when no state was captured that day.
     *
     * @return array<string, int>|null
     */
    public function stateTotalsOn(string $date, AnalyticsPeriod $period): ?array
    {
        $series = $this->stateRows($period, $date, $date);

        return $series[$date] ?? null;
    }

    /**
     * State sums per captured day inside the period.
     *
     * @return array<string, array<string, int>> date => totals
     */
    public function stateSeries(AnalyticsPeriod $period): array
    {
        $last = CarbonImmutable::parse($period->effectiveDateTo(), 'UTC')->subDay()->toDateString();

        return $this->stateRows($period, $period->dateFrom(), $last);
    }

    /** @return array<string, array<string, int>> */
    private function stateRows(AnalyticsPeriod $period, string $fromDate, string $toDateInclusive): array
    {
        $query = DB::table('admin_analytics_daily_snapshots')
            ->where('state_captured', true)
            ->where('snapshot_date', '>=', $fromDate)
            ->where('snapshot_date', '<=', $toDateInclusive);
        $this->facts->scopeOwnedFact($query, 'admin_analytics_daily_snapshots.therapist_id', $period);

        return $query->groupBy('snapshot_date')
            ->orderBy('snapshot_date')
            ->selectRaw('snapshot_date')
            ->selectRaw('SUM(active::int) AS active')
            ->selectRaw('SUM(paying::int) AS paying')
            ->selectRaw('SUM(trial::int) AS trial')
            ->selectRaw('SUM(complimentary::int) AS complimentary')
            ->selectRaw('SUM(in_grace::int) AS in_grace')
            ->selectRaw('SUM(expiring_7::int) AS expiring_7')
            ->get()
            ->mapWithKeys(static fn (object $row): array => [
                CarbonImmutable::parse((string) $row->snapshot_date)->toDateString() => [
                    'active' => (int) $row->active,
                    'paying' => (int) $row->paying,
                    'trial' => (int) $row->trial,
                    'complimentary' => (int) $row->complimentary,
                    'in_grace' => (int) $row->in_grace,
                    'expiring_7' => (int) $row->expiring_7,
                ],
            ])
            ->all();
    }
}
