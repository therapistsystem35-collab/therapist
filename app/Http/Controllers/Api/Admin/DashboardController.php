<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Domains\Analytics\Admin\Services\AdminDashboardService;
use App\Domains\Patients\Services\AdminPatientService;
use App\Domains\Storage\Services\StorageService;
use App\Domains\Subscriptions\Services\AdminBillingService;
use App\Domains\Subscriptions\Support\AdminDashboardMetricFormatter;
use App\Domains\Therapists\Services\TherapistService;
use App\Domains\Users\Repositories\AdminUserRepository;
use App\Http\Resources\AdminDashboardResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Admin portal home (Filament Admin\Pages\Dashboard).
 *
 * GET  /api/admin/dashboard
 * POST /api/admin/dashboard/online-accounts  { ids: presence member ids }
 */
final class DashboardController
{
    public function show(
        TherapistService $therapists,
        AdminPatientService $patients,
        StorageService $storage,
        AdminBillingService $billing,
        AdminDashboardService $dashboard,
    ): AdminDashboardResource {
        $systemStats = $storage->getSystemStats();
        $totalUsedBytes = (int) ($systemStats['total_used_bytes'] ?? 0);
        $totalTherapists = (int) ($systemStats['total_therapists'] ?? 0);

        return new AdminDashboardResource([
            'therapist_stats' => $therapists->stats(),
            'patient_stats' => $patients->stats(),
            'subscription_stats' => $therapists->subscriptionDashboardStats(),
            'monthly_revenue' => $billing->monthlyRevenueDashboardStats(),
            'attention_stats' => $dashboard->attentionStats(),
            'whatsapp_stats' => $dashboard->whatsappMessagesLast24h(),
            'recent_activity' => $dashboard->recentActivity(),
            'storage_labels' => [
                'total' => AdminDashboardMetricFormatter::formatStorage($totalUsedBytes),
                'average' => AdminDashboardMetricFormatter::formatAverageStoragePerTherapist(
                    $totalUsedBytes,
                    $totalTherapists,
                ),
            ],
            'storage_therapist_count' => $totalTherapists,
        ]);
    }

    public function onlineAccounts(Request $request, AdminUserRepository $users): JsonResponse
    {
        $validated = $request->validate([
            'ids' => ['present', 'array', 'max:500'],
            'ids.*' => ['integer', 'min:1'],
        ]);

        $rows = $users->listOnlineAccountsByIds($validated['ids'], (int) $request->user()?->id);

        return response()->json([
            'data' => array_map(static fn (array $row): array => [
                'name' => $row['name'],
                'role' => $row['role'],
                'is_you' => $row['is_you'],
            ], $rows),
        ]);
    }
}
