<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Seeds\Actions\RunCatalogSeederAction;
use App\Core\Seeds\Enums\CatalogSeederKey;
use App\Core\Seeds\Requests\RunCatalogSeederRules;
use App\Http\Data\Admin\System\CatalogSeederData;
use App\Http\Resources\MutationResultResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Admin catalog seeds.
 *
 * GET  /api/admin/seeds
 * POST /api/admin/seeds   answers `data.seeded` = the key; 429 when run too often, 500 when the seeder fails
 */
final class AdminSeedsController
{
    private const int RATE_LIMIT_MAX = 10;

    private const int RATE_LIMIT_DECAY_SECONDS = 60;

    public function index(): JsonResponse
    {
        Gate::authorize('runCatalogSeeder');

        return new JsonResponse(['data' => array_map(CatalogSeederData::forKey(...), CatalogSeederKey::cases())]);
    }

    public function store(Request $request, RunCatalogSeederAction $action): JsonResponse
    {
        Gate::authorize('runCatalogSeeder');

        $validated = $request->validate(RunCatalogSeederRules::rules());

        $catalogKey = CatalogSeederKey::tryFrom($validated['key']);
        if ($catalogKey === null) {
            throw ValidationException::withMessages([
                'key' => 'Unknown catalog seeder.',
            ]);
        }

        $adminId = (int) Auth::id();

        abort_unless(
            RateLimiter::attempt('admin-catalog-seeder:'.$adminId, self::RATE_LIMIT_MAX, static fn (): true => true, self::RATE_LIMIT_DECAY_SECONDS),
            429,
            'Too many seed runs. Please wait a minute and try again.',
        );

        try {
            $action->execute($catalogKey, $adminId);
        } catch (Throwable $e) {
            report($e);
            abort(500, 'Could not run '.$catalogKey->label().'. Check logs and try again.');
        }

        return MutationResultResource::of(['seeded' => $catalogKey->value]);
    }
}
