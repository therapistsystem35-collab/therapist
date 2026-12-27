<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Dashboard;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** GET /api/admin/dashboard: the admin home (AdminDashboardHome::read). */
#[MapName(SnakeCaseMapper::class)]
final class AdminDashboardData extends Data
{
    /**
     * @param  list<AdminDashboardRecentActivityItemData>  $recentActivity
     */
    public function __construct(
        public AdminDashboardTherapistStatsData $therapistStats,
        public AdminDashboardPatientStatsData $patientStats,
        public AdminDashboardSubscriptionStatsData $subscriptionStats,
        public AdminDashboardMonthlyRevenueData $monthlyRevenue,
        public AdminDashboardAttentionStatsData $attentionStats,
        public AdminDashboardWhatsappStatsData $whatsappStats,
        public AdminDashboardStorageLabelsData $storageLabels,
        public int|float $storageTherapistCount,
        #[DataCollectionOf(AdminDashboardRecentActivityItemData::class)]
        public array $recentActivity,
    ) {}
}
