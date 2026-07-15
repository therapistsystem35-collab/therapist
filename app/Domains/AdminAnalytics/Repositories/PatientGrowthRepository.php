<?php

declare(strict_types=1);

namespace App\Domains\AdminAnalytics\Repositories;

use App\Domains\AdminAnalytics\Interface\Repositories\IPatientGrowthRepository;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;

final class PatientGrowthRepository implements IPatientGrowthRepository
{
    public function countNewInRange(Carbon $from, Carbon $to): int
    {
        return (int) DB::table('patients')
            ->whereBetween('created_at', [$from, $to])
            ->count();
    }

    public function countTotal(): int
    {
        return (int) DB::table('patients')->count();
    }

    public function getGrowthBuckets(Carbon $from, Carbon $to, bool $groupByDay): array
    {
        $format = $groupByDay ? 'YYYY-MM-DD' : 'YYYY-MM';
        $labelFormat = $groupByDay ? 'M j' : 'M Y';

        $rows = DB::table('patients')
            ->selectRaw("TO_CHAR(created_at, '{$format}') AS bucket_key")
            ->selectRaw('COUNT(*) AS count')
            ->whereBetween('created_at', [$from, $to])
            ->groupBy('bucket_key')
            ->orderBy('bucket_key')
            ->get();

        $indexed = $rows->keyBy('bucket_key');

        $period = $groupByDay
            ? CarbonPeriod::create($from->copy()->startOfDay(), '1 day', $to->copy()->startOfDay())
            : CarbonPeriod::create($from->copy()->startOfMonth(), '1 month', $to->copy()->startOfMonth());

        $buckets = [];

        foreach ($period as $date) {
            $key = $groupByDay
                ? $date->format('Y-m-d')
                : $date->format('Y-m');

            $buckets[] = [
                'bucket_key' => $key,
                'label' => $date->format($labelFormat),
                'count' => (int) ($indexed[$key]->count ?? 0),
            ];
        }

        return $buckets;
    }
}
