<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Domains\Users\Models\User;
use App\Http\Resources\MeResource;
use Illuminate\Http\Request;

/**
 * GET /api/me — the signed-in user for the SPA (any role).
 */
final class MeController
{
    public function __invoke(Request $request): MeResource
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $user->loadMissing(['therapistProfile', 'patient']);

        return new MeResource($user);
    }
}
