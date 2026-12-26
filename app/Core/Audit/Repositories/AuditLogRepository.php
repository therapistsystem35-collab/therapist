<?php

declare(strict_types=1);

namespace App\Core\Audit\Repositories;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Models\AuditLog;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Patients\Models\Patient;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;

final class AuditLogRepository
{
    public function listRecent(int $limit): Collection
    {
        return AuditLog::query()
            ->with(['user:id,first_name,middle_name,last_name,email,role'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(max(1, min($limit, 500)))
            ->get();
    }

    public function find(int $id): ?AuditLog
    {
        return AuditLog::query()->find($id);
    }

    /**
     * @return list<string>
     */
    public function listDistinctActions(): array
    {
        /** @var list<string> */
        return cache()->remember(
            'audit_logs:distinct:actions',
            60,
            fn (): array => AuditLog::query()
                ->distinct()
                ->orderBy('action')
                ->pluck('action')
                ->map(fn (mixed $a): string => (string) $a)
                ->values()
                ->all(),
        );
    }

    /**
     * @return array<string, int>
     */
    public function countByAction(): array
    {
        return cache()->remember(
            'audit_logs:counts:action',
            60,
            fn (): array => AuditLog::query()
                ->select('action')
                ->selectRaw('COUNT(*) as aggregate')
                ->groupBy('action')
                ->pluck('aggregate', 'action')
                ->map(fn (mixed $count): int => (int) $count)
                ->all(),
        );
    }

    /**
     * @return array<string, int>
     */
    public function countByEntityType(): array
    {
        return cache()->remember(
            'audit_logs:counts:entity_type',
            60,
            fn (): array => AuditLog::query()
                ->whereNotNull('entity_type')
                ->select('entity_type')
                ->selectRaw('COUNT(*) as aggregate')
                ->groupBy('entity_type')
                ->pluck('aggregate', 'entity_type')
                ->map(fn (mixed $count): int => (int) $count)
                ->all(),
        );
    }

    public function whatsAppUsageCounts(int $therapistUserId, Carbon $from, Carbon $to): array
    {
        $activation = (int) AuditLog::query()
            ->join('patients', 'patients.id', '=', 'audit_logs.entity_id')
            ->where('audit_logs.action', AuditAction::PatientPortalActivationSent)
            ->where('audit_logs.entity_type', Patient::class)
            ->where('patients.therapist_id', $therapistUserId)
            ->where('audit_logs.created_at', '>=', $from)
            ->where('audit_logs.created_at', '<=', $to)
            ->count();

        $reminders = (int) AuditLog::query()
            ->join('appointment_schedules', 'appointment_schedules.id', '=', 'audit_logs.entity_id')
            ->where('audit_logs.action', AuditAction::ReminderSent)
            ->where('audit_logs.entity_type', AppointmentSchedule::class)
            ->where('appointment_schedules.therapist_id', $therapistUserId)
            ->where('audit_logs.created_at', '>=', $from)
            ->where('audit_logs.created_at', '<=', $to)
            ->count();

        return [
            'activation' => $activation,
            'reminders' => $reminders,
        ];
    }

    /**
     * `reminder.sent` audit rows for one therapist's appointments, bucketed by
     * the appointment date. "Sent" means handed to the provider — delivery
     * receipts are not tracked.
     *
     * @return array<string, int> bucket key (Y-m-d when $groupByDay, else Y-m) => count
     */
    public function reminderSentCountsBySentDate(
        int $therapistUserId,
        Carbon $from,
        Carbon $to,
        bool $groupByDay,
    ): array {
        $bucketFormat = $groupByDay ? 'YYYY-MM-DD' : 'YYYY-MM';

        return AuditLog::query()
            ->join('appointment_schedules', 'appointment_schedules.id', '=', 'audit_logs.entity_id')
            ->where('audit_logs.action', AuditAction::ReminderSent)
            ->where('audit_logs.entity_type', AppointmentSchedule::class)
            ->where('appointment_schedules.therapist_id', $therapistUserId)
            ->whereBetween('appointment_schedules.date', [$from->toDateString(), $to->toDateString()])
            ->selectRaw("TO_CHAR(appointment_schedules.date, '{$bucketFormat}') AS bucket_key")
            ->selectRaw('COUNT(*) AS aggregate')
            ->groupBy('bucket_key')
            ->pluck('aggregate', 'bucket_key')
            ->map(static fn (mixed $count): int => (int) $count)
            ->all();
    }

    public function countAutomatedWhatsAppMessagesSince(Carbon $since): array
    {
        /** @var array<string, int> $counts */
        $counts = AuditLog::query()
            ->whereIn('action', [AuditAction::PatientPortalActivationSent, AuditAction::ReminderSent])
            ->where('created_at', '>=', $since)
            ->select('action')
            ->selectRaw('COUNT(*) as aggregate')
            ->groupBy('action')
            ->pluck('aggregate', 'action')
            ->map(fn (mixed $count): int => (int) $count)
            ->all();

        $activation = $counts[AuditAction::PatientPortalActivationSent->value] ?? 0;
        $reminders = $counts[AuditAction::ReminderSent->value] ?? 0;

        return [
            'activation' => $activation,
            'reminders' => $reminders,
            'total' => $activation + $reminders,
        ];
    }
}
