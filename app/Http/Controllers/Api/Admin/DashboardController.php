<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Analytics\Services\AdminDashboardHome;
use App\Domains\Users\Repositories\AdminUserRepository;
use App\Domains\Users\Requests\OnlineAccountsRules;
use App\Http\Data\Admin\Dashboard\AdminDashboardData;
use App\Http\Data\Admin\Dashboard\OnlineAccountData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Admin portal home.
 *
 * GET  /api/admin/dashboard
 * POST /api/admin/dashboard/online-accounts  { ids: presence member ids }
 */
final class DashboardController
{
    public function show(AdminDashboardHome $home): JsonResponse
    {
        $data = $home->read();

        return new JsonResponse(['data' => AdminDashboardData::from([
            'therapist_stats' => $data->therapistStats,
            'patient_stats' => $data->patientStats,
            'subscription_stats' => $data->subscriptionStats,
            'monthly_revenue' => $data->monthlyRevenue,
            'attention_stats' => $data->attentionStats,
            'whatsapp_stats' => $data->whatsappStats,
            'storage_labels' => $data->storageLabels,
            'storage_therapist_count' => $data->storageTherapistCount,
            'recent_activity' => $data->recentActivity,
        ])]);
    }

    public function onlineAccounts(Request $request, AdminUserRepository $users): JsonResponse
    {
        $validated = $request->validate(OnlineAccountsRules::rules());

        $rows = $users->listOnlineAccountsByIds($validated['ids'], (int) $request->user()?->id);

        return new JsonResponse(['data' => OnlineAccountData::collect($rows)]);
    }
}
