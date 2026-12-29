<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Domains\Analytics\Admin\Services\TherapistWhatsAppUsageService;
use App\Domains\Therapists\Requests\AdminTherapistRules;
use App\Http\Controllers\Api\Admin\Support\AdminTherapistLocator;
use App\Http\Data\Admin\Therapists\TherapistActivityData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class AdminTherapistActivityController
{
    public function show(Request $request, string $therapist, AdminTherapistLocator $locator, TherapistWhatsAppUsageService $usage): JsonResponse
    {
        $profile = $locator->profile($therapist);
        Gate::authorize('view', $profile);

        $validated = $request->validate(AdminTherapistRules::activity());

        $row = $usage->getUsage(
            (int) $profile->user_id,
            (string) ($validated['period'] ?? 'monthly'),
            $validated['from'] ?? null,
            $validated['to'] ?? null,
        );

        return new JsonResponse(['data' => TherapistActivityData::forUsage($row)]);
    }
}
