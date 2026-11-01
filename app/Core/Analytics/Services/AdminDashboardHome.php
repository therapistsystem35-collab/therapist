<?php

declare(strict_types=1);

namespace App\Core\Analytics\Services;

use App\Core\Analytics\DTO\AdminDashboardHomeData;
use App\Domains\Analytics\Admin\Services\AdminDashboardService;
use App\Domains\Patients\Services\AdminPatientService;
use App\Domains\Storage\Services\StorageService;
use App\Domains\Subscriptions\Services\AdminBillingService;
use App\Domains\Subscriptions\Support\AdminDashboardMetricFormatter;
use App\Domains\Therapists\Services\TherapistService;

/**
 * One read for the admin home. The API resource and the Filament page both use it.
 */
final class AdminDashboardHome
{
    public function __construct(
        private readonly TherapistService $therapists,
        private readonly AdminPatientService $patients,
        private readonly StorageService $storage,
        private readonly AdminBillingService $billing,
        private readonly AdminDashboardService $dashboard,
    ) {}

    public function read(): AdminDashboardHomeData
    {
        $systemStats = $this->storage->getSystemStats();
        $totalUsedBytes = (int) ($systemStats['total_used_bytes'] ?? 0);
        $totalTherapists = (int) ($systemStats['total_therapists'] ?? 0);

        return new AdminDashboardHomeData(
            therapistStats: $this->therapists->stats(),
            patientStats: $this->patients->stats(),
            systemStats: $systemStats,
            subscriptionStats: $this->therapists->subscriptionDashboardStats(),
            monthlyRevenue: $this->billing->monthlyRevenueDashboardStats(),
            attentionStats: $this->dashboard->attentionStats(),
            whatsappStats: $this->dashboard->whatsappMessagesLast24h(),
            recentActivity: $this->dashboard->recentActivity(),
            storageLabels: [
                'total' => AdminDashboardMetricFormatter::formatStorage($totalUsedBytes),
                'average' => AdminDashboardMetricFormatter::formatAverageStoragePerTherapist(
                    $totalUsedBytes,
                    $totalTherapists,
                ),
            ],
            storageTherapistCount: $totalTherapists,
        );
    }
}
