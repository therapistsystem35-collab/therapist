<?php

declare(strict_types=1);

namespace App\Core\Audit\Repositories;

use App\Core\Audit\Models\AuditLog;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Enums\UserRole;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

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

    /**
     * Legacy admin-table helper. Caps OFFSET depth so deep pages cannot scan
     * unbounded rows; prefer {@see SystemActivityAdminService::paginate()} (keyset).
     */
    public function paginateForAdminTable(
        int $page,
        int $perPage,
        ?string $search,
        ?string $roleFilter,
        ?string $actionKey,
        string $datePreset,
        ?string $dateFrom,
        ?string $dateTo,
    ): LengthAwarePaginator {
        $perPage = max(1, $perPage);
        $maxOffset = 2000;
        $maxPage = max(1, (int) floor($maxOffset / $perPage) + 1);

        $query = AuditLog::query();
        $this->applyAdminFilters($query, $search, $roleFilter, $actionKey, $datePreset, $dateFrom, $dateTo);
        $query->orderByDesc($query->qualifyColumn('created_at'))
            ->orderByDesc($query->qualifyColumn('id'));

        // Bound the count scan: never count past maxOffset + one page.
        $bounded = (clone $query)
            ->select($query->qualifyColumn('id'))
            ->limit($maxOffset + $perPage)
            ->get()
            ->count();

        $lastPage = min($maxPage, max(1, (int) ceil($bounded / $perPage)));
        $page = max(1, min($page, $lastPage));

        /** @var Collection<int, AuditLog> $items */
        $items = (clone $query)
            ->skip(($page - 1) * $perPage)
            ->take($perPage)
            ->get();

        return new LengthAwarePaginator(
            $items,
            $bounded,
            $perPage,
            $page,
            [
                'path' => LengthAwarePaginator::resolveCurrentPath(),
                'pageName' => 'page',
            ],
        );
    }

    public function countCreatedSince(Carbon $moment): int
    {
        return AuditLog::query()->where('created_at', '>=', $moment)->count();
    }

    public function countActionLikeSince(string $pattern, Carbon $moment): int
    {
        return AuditLog::query()
            ->where('created_at', '>=', $moment)
            ->where('action', 'like', $pattern)
            ->count();
    }

    public function countWithUserSince(Carbon $moment): int
    {
        return AuditLog::query()
            ->where('created_at', '>=', $moment)
            ->whereNotNull('user_id')
            ->count();
    }

    public function countWithoutUserSince(Carbon $moment): int
    {
        return AuditLog::query()
            ->where('created_at', '>=', $moment)
            ->whereNull('user_id')
            ->count();
    }

    public function deleteById(int $id): bool
    {
        return AuditLog::query()->whereKey($id)->delete() > 0;
    }

    public function whatsAppUsageCounts(int $therapistUserId, Carbon $from, Carbon $to): array
    {
        $activation = (int) AuditLog::query()
            ->join('patients', 'patients.id', '=', 'audit_logs.entity_id')
            ->where('audit_logs.action', 'patient.portal_activation_sent')
            ->where('audit_logs.entity_type', Patient::class)
            ->where('patients.therapist_id', $therapistUserId)
            ->where('audit_logs.created_at', '>=', $from)
            ->where('audit_logs.created_at', '<=', $to)
            ->count();

        $reminders = (int) AuditLog::query()
            ->join('appointment_schedules', 'appointment_schedules.id', '=', 'audit_logs.entity_id')
            ->where('audit_logs.action', 'reminder.sent')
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
            ->where('audit_logs.action', 'reminder.sent')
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
            ->whereIn('action', ['patient.portal_activation_sent', 'reminder.sent'])
            ->where('created_at', '>=', $since)
            ->select('action')
            ->selectRaw('COUNT(*) as aggregate')
            ->groupBy('action')
            ->pluck('aggregate', 'action')
            ->map(fn (mixed $count): int => (int) $count)
            ->all();

        $activation = $counts['patient.portal_activation_sent'] ?? 0;
        $reminders = $counts['reminder.sent'] ?? 0;

        return [
            'activation' => $activation,
            'reminders' => $reminders,
            'total' => $activation + $reminders,
        ];
    }

    public function deleteManyByIds(array $ids): int
    {
        $clean = array_values(array_unique(array_filter(array_map(
            static fn ($id): int => (int) $id,
            $ids,
        ), static fn (int $id): bool => $id > 0)));

        if ($clean === []) {
            return 0;
        }

        return (int) AuditLog::query()->whereIn('id', $clean)->delete();
    }

    private function applyAdminFilters(
        Builder $query,
        ?string $search,
        ?string $roleFilter,
        ?string $actionKey,
        string $datePreset,
        ?string $dateFrom,
        ?string $dateTo,
    ): void {
        if ($search !== null && $search !== '') {
            $term = '%'.$this->escapeLike($search).'%';
            $query->where(function (Builder $q) use ($term): void {
                $q->where($q->qualifyColumn('action'), 'like', $term)
                    ->orWhere($q->qualifyColumn('entity_type'), 'like', $term)
                    ->orWhereHas('user', function (Builder $uq) use ($term): void {
                        $uq->where('email', 'like', $term);
                    });
            });
        }

        if ($actionKey !== null && $actionKey !== '') {
            $query->where($query->qualifyColumn('action'), $actionKey);
        }

        match ($roleFilter) {
            'Admin' => $query->whereHas('user', fn (Builder $uq): Builder => $uq->where('role', UserRole::Admin)),
            'Therapist' => $query->whereHas('user', fn (Builder $uq): Builder => $uq->where('role', UserRole::Therapist)),
            'Patient' => $query->whereHas('user', fn (Builder $uq): Builder => $uq->where('role', UserRole::Patient)),
            'System' => $query->whereNull($query->qualifyColumn('user_id')),
            default => null,
        };

        $now = Carbon::now();
        match ($datePreset) {
            '24h' => $query->where($query->qualifyColumn('created_at'), '>=', $now->copy()->subDay()),
            '7d' => $query->where($query->qualifyColumn('created_at'), '>=', $now->copy()->subDays(7)),
            '30d' => $query->where($query->qualifyColumn('created_at'), '>=', $now->copy()->subDays(30)),
            'custom' => $this->applyCustomDateRange($query, $dateFrom, $dateTo),
            default => null,
        };
    }

    private function applyCustomDateRange(Builder $query, ?string $dateFrom, ?string $dateTo): void
    {
        if ($dateFrom !== null && $dateFrom !== '') {
            try {
                $start = Carbon::parse($dateFrom)->startOfDay();
                $query->where($query->qualifyColumn('created_at'), '>=', $start);
            } catch (\Throwable) {
            }
        }

        if ($dateTo !== null && $dateTo !== '') {
            try {
                $end = Carbon::parse($dateTo)->endOfDay();
                $query->where($query->qualifyColumn('created_at'), '<=', $end);
            } catch (\Throwable) {
            }
        }
    }

    private function escapeLike(string $value): string
    {
        return addcslashes($value, '%_\\');
    }
}
