<?php

declare(strict_types=1);

namespace App\Domains\AdminAnalytics\Repositories;

use App\Domains\AdminAnalytics\DTO\TherapistLimitRowDTO;
use App\Domains\AdminAnalytics\Interface\Repositories\ITherapistLimitsRepository;
use Illuminate\Support\Facades\DB;

final class TherapistLimitsRepository implements ITherapistLimitsRepository
{
    private const int DEFAULT_QUOTA_MB = 5120;

    public function listNearLimits(int $limit = 10): array
    {
        $usedPercentSql = sprintf(
            'COALESCE(file_usage_totals.used_bytes, 0) * 100.0 / NULLIF(COALESCE(therapist_profiles.max_storage, %d)::BIGINT * 1024 * 1024, 0)',
            self::DEFAULT_QUOTA_MB,
        );

        $rows = DB::table('therapist_profiles')
            ->join('users', 'users.id', '=', 'therapist_profiles.user_id')
            ->leftJoinSub(
                DB::table('file_usage')
                    ->select([
                        'uploaded_by',
                        DB::raw('COALESCE(SUM(file_size), 0) AS used_bytes'),
                    ])
                    ->whereNotNull('uploaded_by')
                    ->groupBy('uploaded_by'),
                'file_usage_totals',
                'file_usage_totals.uploaded_by',
                '=',
                'therapist_profiles.user_id',
            )
            ->select([
                'therapist_profiles.id AS profile_id',
                DB::raw("TRIM(CONCAT(users.first_name, ' ', users.last_name)) AS full_name"),
                DB::raw("ROUND({$usedPercentSql}, 1) AS used_percent"),
                DB::raw('COALESCE(file_usage_totals.used_bytes, 0) AS used_bytes'),
                DB::raw('COALESCE(therapist_profiles.max_storage, '.self::DEFAULT_QUOTA_MB.') AS max_storage'),
                'therapist_profiles.subscription_ends_at',
            ])
            ->where('users.is_active', true)
            ->where(function ($query) use ($usedPercentSql): void {
                $query->whereRaw("{$usedPercentSql} >= 80")
                    ->orWhere(function ($inner): void {
                        $inner->whereNotNull('therapist_profiles.subscription_ends_at')
                            ->whereBetween('therapist_profiles.subscription_ends_at', [
                                now()->startOfDay(),
                                now()->addDays(30)->endOfDay(),
                            ]);
                    });
            })
            ->orderByRaw("{$usedPercentSql} DESC NULLS LAST")
            ->orderBy('therapist_profiles.subscription_ends_at')
            ->limit($limit)
            ->get();

        return $rows->map(function (object $row): TherapistLimitRowDTO {
            $usedPercent = (float) $row->used_percent;
            $usedBytes = (int) $row->used_bytes;
            $maxStorageMb = (int) $row->max_storage;
            $quotaBytes = $maxStorageMb * 1024 * 1024;

            $storageHigh = $usedPercent >= 80;
            $subscriptionEndsAt = $row->subscription_ends_at !== null
                ? (string) $row->subscription_ends_at
                : null;

            $subscriptionSoon = $subscriptionEndsAt !== null
                && now()->between(
                    now()->startOfDay(),
                    now()->addDays(30)->endOfDay(),
                )
                && now()->lessThanOrEqualTo(\Illuminate\Support\Carbon::parse($subscriptionEndsAt));

            $limitType = match (true) {
                $storageHigh && $subscriptionSoon => 'storage_and_subscription',
                $storageHigh => 'storage',
                default => 'subscription',
            };

            $limitTypeLabel = match ($limitType) {
                'storage_and_subscription' => 'Storage and subscription',
                'storage' => $usedPercent >= 95 ? 'Storage at limit' : 'Storage near limit',
                default => 'Subscription expiring',
            };

            return new TherapistLimitRowDTO(
                profileId: (int) $row->profile_id,
                name: (string) $row->full_name,
                storagePercent: $usedPercent,
                storageLabel: $this->formatStorageLabel($usedBytes, $quotaBytes),
                subscriptionEndsAt: $subscriptionEndsAt !== null
                    ? \Illuminate\Support\Carbon::parse($subscriptionEndsAt)->format('M j, Y')
                    : null,
                limitType: $limitType,
                limitTypeLabel: $limitTypeLabel,
            );
        })->all();
    }

    private function formatStorageLabel(int $usedBytes, int $quotaBytes): string
    {
        $usedMb = round($usedBytes / (1024 * 1024), 1);
        $quotaMb = round($quotaBytes / (1024 * 1024), 1);

        return "{$usedMb} MB / {$quotaMb} MB";
    }
}
