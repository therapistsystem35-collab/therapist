<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Analytics\Services\AdminDashboardHome;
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
    public function show(AdminDashboardHome $home): AdminDashboardResource
    {
        $data = $home->read();

        return new AdminDashboardResource([
            'therapist_stats' => $data->therapistStats,
            'patient_stats' => $data->patientStats,
            'subscription_stats' => $data->subscriptionStats,
            'monthly_revenue' => $data->monthlyRevenue,
            'attention_stats' => $data->attentionStats,
            'whatsapp_stats' => $data->whatsappStats,
            'recent_activity' => $data->recentActivity,
            'storage_labels' => $data->storageLabels,
            'storage_therapist_count' => $data->storageTherapistCount,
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
