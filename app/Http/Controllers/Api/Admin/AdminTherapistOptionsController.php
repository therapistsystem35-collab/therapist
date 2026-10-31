<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Support\EncryptedId;
use App\Domains\Therapists\Models\TherapistProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

/** Active therapists for admin patient-create select. */
final class AdminTherapistOptionsController extends Controller
{
    public function __invoke(): JsonResponse
    {
        Gate::authorize('viewAny', TherapistProfile::class);

        $options = TherapistProfile::query()
            ->withLinkedUser()
            ->with('user')
            ->whereHas('user', static fn ($q) => $q->where('is_active', true))
            ->orderByDesc('id')
            ->limit(200)
            ->get()
            ->map(static function (TherapistProfile $profile): array {
                return [
                    'id' => EncryptedId::encode((int) $profile->id),
                    'name' => $profile->user?->fullName() ?? '—',
                ];
            })
            ->values();

        return response()->json(['data' => $options]);
    }
}
