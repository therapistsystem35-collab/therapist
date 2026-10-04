<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Actions;

use App\Domains\Analytics\Admin\Interface\Repositories\IAdminAnalyticsRepository;
use App\Domains\Analytics\Admin\Services\AdminAnalyticsDefinitionsService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class CaptureAdminAnalyticsDailySnapshotAction
{
    public function __construct(
        private readonly IAdminAnalyticsRepository $repository,
    ) {}

    public function execute(?CarbonImmutable $date = null): int
    {
        $snapshotDate = ($date ?? CarbonImmutable::now(AdminAnalyticsDefinitionsService::PLATFORM_TIMEZONE)->subDay())
            ->setTimezone(AdminAnalyticsDefinitionsService::PLATFORM_TIMEZONE)
            ->startOfDay();
        $rows = $this->repository->snapshotRows($snapshotDate);

        if ($rows === []) {
            return 0;
        }

        DB::table('admin_analytics_daily_snapshots')->upsert(
            $rows,
            ['snapshot_date', 'therapist_id'],
            [
                'plan_id', 'active', 'paying', 'trial', 'patients', 'appointments',
                'reminders_sent', 'reminders_failed', 'storage_bytes',
                'revenue_by_currency', 'updated_at',
            ],
        );

        return count($rows);
    }
}
