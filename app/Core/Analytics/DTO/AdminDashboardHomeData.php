<?php

declare(strict_types=1);

namespace App\Core\Analytics\DTO;

/**
 * Figures for the admin home. The API and the Filament page both read this.
 */
final readonly class AdminDashboardHomeData
{
    /**
     * @param  array<string, mixed>  $therapistStats
     * @param  array<string, mixed>  $patientStats
     * @param  array<string, mixed>  $systemStats
     * @param  array<string, mixed>  $subscriptionStats
     * @param  array<string, mixed>  $monthlyRevenue
     * @param  array<string, mixed>  $attentionStats
     * @param  array<string, mixed>  $whatsappStats
     * @param  list<array<string, mixed>>  $recentActivity
     * @param  array{total: string, average: string}  $storageLabels
     */
    public function __construct(
        public array $therapistStats,
        public array $patientStats,
        public array $systemStats,
        public array $subscriptionStats,
        public array $monthlyRevenue,
        public array $attentionStats,
        public array $whatsappStats,
        public array $recentActivity,
        public array $storageLabels,
        public int $storageTherapistCount,
    ) {}
}
