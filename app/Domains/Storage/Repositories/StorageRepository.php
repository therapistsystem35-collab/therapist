<?php

declare(strict_types=1);

namespace App\Domains\Storage\Repositories;

use App\Core\Support\Like;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class StorageRepository
{
    private const int DEFAULT_QUOTA_MB = 5120;

    public function __construct(
        private readonly FileUsageRepository $fileUsageRepository,
    ) {}

    public function getUsedBytes(int $therapistProfileId): int
    {
        $therapistUserId = $this->therapistUserIdForProfile($therapistProfileId);

        return $this->fileUsageRepository->sumBytesForTherapist($therapistUserId);
    }

    public function getRecordedUsedBytes(int $therapistProfileId): int
    {
        return (int) (DB::table('therapist_profiles')
            ->where('id', $therapistProfileId)
            ->value('storage_used_bytes') ?? 0);
    }

    public function getQuotaMb(int $therapistProfileId): int
    {
        $value = DB::table('therapist_profiles')
            ->where('id', $therapistProfileId)
            ->value('max_storage');

        return (int) ($value ?? self::DEFAULT_QUOTA_MB);
    }

    public function getFileCount(int $therapistProfileId): int
    {
        $therapistUserId = $this->therapistUserIdForProfile($therapistProfileId);

        return $this->fileUsageRepository->countFilesForTherapist($therapistUserId);
    }

    public function calculateActualUsedBytes(int $therapistProfileId): int
    {
        $therapistUserId = $this->therapistUserIdForProfile($therapistProfileId);

        return $this->fileUsageRepository->sumBytesForTherapist($therapistUserId);
    }

    /**
     * Actual file_usage totals vs recorded storage_used_bytes for every profile.
     *
     * @return Collection<int, object{id: int, recorded_bytes: int, actual_bytes: int}>
     */
    public function listActualVsRecordedBytes(): Collection
    {
        return $this->therapistUsageBaseQuery()
            ->select([
                'therapist_profiles.id',
                DB::raw('COALESCE(therapist_profiles.storage_used_bytes, 0) AS recorded_bytes'),
                DB::raw('COALESCE(file_usage_totals.used_bytes, 0) AS actual_bytes'),
            ])
            ->orderBy('therapist_profiles.id')
            ->get()
            ->map(static function (object $row): object {
                return (object) [
                    'id' => (int) $row->id,
                    'recorded_bytes' => (int) $row->recorded_bytes,
                    'actual_bytes' => (int) $row->actual_bytes,
                ];
            });
    }

    /**
     * Compare-and-set: a profile is only written while its counter still holds the value the
     * reconcile read. An upload or delete that moved the counter in between wins, and that
     * profile is left for the next run instead of being overwritten with a stale total.
     *
     * @param  array<int, array{expected: int, actual: int}>  $changesByProfileId  therapist_profile.id => counts
     * @return list<int> the profile ids actually written
     */
    public function compareAndSetUsedBytes(array $changesByProfileId): array
    {
        if ($changesByProfileId === []) {
            return [];
        }

        $rows = [];
        $bindings = [];

        foreach ($changesByProfileId as $profileId => $change) {
            $rows[] = '(?::bigint, ?::bigint, ?::bigint)';
            $bindings[] = (int) $profileId;
            $bindings[] = (int) $change['expected'];
            $bindings[] = (int) $change['actual'];
        }

        $updated = DB::select(
            'UPDATE therapist_profiles AS tp
             SET storage_used_bytes = v.actual, updated_at = NOW()
             FROM (VALUES '.implode(', ', $rows).') AS v(id, expected, actual)
             WHERE tp.id = v.id
               AND COALESCE(tp.storage_used_bytes, 0) = v.expected
             RETURNING tp.id',
            $bindings,
        );

        return array_values(array_map(static fn (object $row): int => (int) $row->id, $updated));
    }

    public function updateQuotaMb(int $therapistProfileId, int $quotaMb): void
    {
        DB::table('therapist_profiles')
            ->where('id', $therapistProfileId)
            ->update(['max_storage' => $quotaMb]);
    }

    public function tryReserveBytes(int $therapistProfileId, int $bytes): bool
    {
        if ($bytes <= 0) {
            return true;
        }

        $affected = DB::update(
            'UPDATE therapist_profiles
             SET storage_used_bytes = storage_used_bytes + ?
             WHERE id = ?
               AND (
                   max_storage = -1
                   OR storage_used_bytes + ? <= (COALESCE(max_storage, ?)::bigint * 1024 * 1024)
               )',
            [$bytes, $therapistProfileId, $bytes, self::DEFAULT_QUOTA_MB],
        );

        return $affected > 0;
    }

    public function releaseReservedBytes(int $therapistProfileId, int $bytes): void
    {
        if ($bytes <= 0) {
            return;
        }

        DB::update(
            'UPDATE therapist_profiles
             SET storage_used_bytes = CASE
                 WHEN storage_used_bytes >= ? THEN storage_used_bytes - ?
                 ELSE 0
             END
             WHERE id = ?',
            [$bytes, $bytes, $therapistProfileId],
        );
    }

    public function getSystemStats(): array
    {
        $row = $this->therapistUsageBaseQuery()
            ->selectRaw("
                COALESCE(SUM(COALESCE(file_usage_totals.used_bytes, 0)), 0) AS total_used_bytes,
                COUNT(*) AS total_therapists,
                COUNT(CASE WHEN {$this->usedPercentSql('file_usage_totals.used_bytes', 'therapist_profiles.max_storage')} >= 95
                    THEN 1 END) AS at_limit_count,
                COUNT(CASE WHEN {$this->usedPercentSql('file_usage_totals.used_bytes', 'therapist_profiles.max_storage')} >= 80
                    AND {$this->usedPercentSql('file_usage_totals.used_bytes', 'therapist_profiles.max_storage')} < 95
                    THEN 1 END) AS near_limit_count
            ")
            ->first();

        return [
            'total_used_bytes' => (int) $row->total_used_bytes,
            'at_limit_count' => (int) $row->at_limit_count,
            'near_limit_count' => (int) $row->near_limit_count,
            'total_therapists' => (int) $row->total_therapists,
        ];
    }

    public function listWithUsage(string $search): Collection
    {
        return $this->therapistUsageBaseQuery()
            ->join('users', 'users.id', '=', 'therapist_profiles.user_id')
            ->select([
                'therapist_profiles.id',
                DB::raw('COALESCE(file_usage_totals.used_bytes, 0) AS storage_used_bytes'),
                DB::raw('COALESCE(file_usage_totals.file_count, 0) AS file_count'),
                DB::raw('COALESCE(therapist_profiles.max_storage, '.self::DEFAULT_QUOTA_MB.') AS max_storage'),
                DB::raw("CONCAT(users.first_name, ' ', users.last_name) AS full_name"),
                'users.email',
                'users.phone',
                DB::raw("
                    ROUND(
                        {$this->usedPercentSql('file_usage_totals.used_bytes', 'therapist_profiles.max_storage')},
                        1
                    ) AS used_percent
                "),
            ])
            ->when(! blank($search), function (Builder $query) use ($search): void {
                $term = Like::contains(mb_strtolower($search));
                $query->where(function (Builder $inner) use ($term): void {
                    $inner->whereRaw('LOWER(users.first_name) LIKE ?', [$term])
                        ->orWhereRaw('LOWER(users.last_name) LIKE ?', [$term])
                        ->orWhereRaw("LOWER(CONCAT(users.first_name, ' ', users.last_name)) LIKE ?", [$term])
                        ->orWhereRaw('LOWER(users.email) LIKE ?', [$term])
                        ->orWhereRaw('users.phone LIKE ?', [$term])
                        ->orWhereRaw('LOWER(CAST(therapist_profiles.id AS TEXT)) LIKE ?', [$term]);
                });
            })
            ->orderByRaw('used_percent DESC NULLS LAST')
            ->orderBy('therapist_profiles.id')
            ->get();
    }

    private function therapistUsageBaseQuery(): Builder
    {
        return DB::table('therapist_profiles')
            ->leftJoinSub(
                $this->fileUsageTotalsSubquery(),
                'file_usage_totals',
                function (JoinClause $join): void {
                    $join->on('file_usage_totals.uploaded_by', '=', 'therapist_profiles.user_id');
                },
            );
    }

    private function fileUsageTotalsSubquery(): Builder
    {
        return DB::table('file_usage')
            ->select([
                'uploaded_by',
                DB::raw('COALESCE(SUM(file_size), 0) AS used_bytes'),
                DB::raw('COUNT(*) AS file_count'),
            ])
            ->whereNotNull('uploaded_by')
            ->groupBy('uploaded_by');
    }

    private function usedPercentSql(string $usedBytesColumn, string $quotaMbColumn): string
    {
        return sprintf(
            'COALESCE(%1$s, 0) * 100.0 / NULLIF(COALESCE(%2$s, %3$d)::BIGINT * 1024 * 1024, 0)',
            $usedBytesColumn,
            $quotaMbColumn,
            self::DEFAULT_QUOTA_MB,
        );
    }

    private function therapistUserIdForProfile(int $therapistProfileId): int
    {
        return (int) DB::table('therapist_profiles')
            ->where('id', $therapistProfileId)
            ->value('user_id');
    }
}
