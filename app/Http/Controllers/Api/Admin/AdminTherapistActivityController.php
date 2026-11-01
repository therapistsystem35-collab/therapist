<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Domains\Analytics\Admin\Services\TherapistWhatsAppUsageService;
use App\Http\Controllers\Api\Admin\Support\AdminTherapistLocator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class AdminTherapistActivityController
{
    public function show(Request $request, string $therapist, AdminTherapistLocator $locator, TherapistWhatsAppUsageService $usage): JsonResponse
    {
        $profile = $locator->profile($therapist);
        Gate::authorize('view', $profile);

        $validated = $request->validate([
            'period' => ['sometimes', 'string', 'max:40'],
            'from' => ['sometimes', 'nullable', 'date'],
            'to' => ['sometimes', 'nullable', 'date'],
        ]);

        $row = $usage->getUsage(
            (int) $profile->user_id,
            (string) ($validated['period'] ?? 'monthly'),
            $validated['from'] ?? null,
            $validated['to'] ?? null,
        );

        return response()->json([
            'data' => [
                'activation' => $row->activation,
                'reminders' => $row->reminders,
                'total' => $row->total,
                'period_label' => $row->periodLabel,
            ],
        ]);
    }
}
