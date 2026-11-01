<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Seeds\Actions\RunCatalogSeederAction;
use App\Core\Seeds\Enums\CatalogSeederKey;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Admin catalog seeds (Filament Seeds).
 *
 * GET  /api/admin/seeds
 * POST /api/admin/seeds
 */
final class AdminSeedsController
{
    private const int RATE_LIMIT_MAX = 10;

    private const int RATE_LIMIT_DECAY_SECONDS = 60;

    public function index(): JsonResponse
    {
        Gate::authorize('runCatalogSeeder');

        return response()->json([
            'data' => CatalogSeederKey::catalog(),
        ]);
    }

    public function store(Request $request, RunCatalogSeederAction $action): JsonResponse
    {
        Gate::authorize('runCatalogSeeder');

        $validated = $request->validate([
            'key' => ['required', 'string', 'max:64'],
        ]);

        $catalogKey = CatalogSeederKey::tryFrom($validated['key']);
        if ($catalogKey === null) {
            throw ValidationException::withMessages([
                'key' => 'Unknown catalog seeder.',
            ]);
        }

        $adminId = (int) Auth::id();
        $rateKey = 'admin-catalog-seeder:'.$adminId;

        if (! RateLimiter::attempt($rateKey, self::RATE_LIMIT_MAX, static fn (): true => true, self::RATE_LIMIT_DECAY_SECONDS)) {
            return response()->json([
                'title' => 'Too many seed runs. Please wait a minute and try again.',
            ], 429);
        }

        try {
            $action->execute($catalogKey, $adminId);
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'title' => 'Could not run '.$catalogKey->label().'. Check logs and try again.',
            ], 500);
        }

        return response()->json([
            'title' => $catalogKey->label().' seeded successfully.',
        ]);
    }
}
