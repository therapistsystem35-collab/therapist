<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Shared;

use App\Core\Filament\SpaShellBuilder;
use App\Domains\Users\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/{admin|physio|patient}/shell — sidebar, header, page search and brand data for the React shells
 * (migration Phase 1.6). Same values the Filament shell-open views compute per request today.
 */
final class ShellController
{
    public function __invoke(Request $request, SpaShellBuilder $builder): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $panel = (string) $request->route()?->defaults['panel'];

        return response()->json(['data' => $builder->build($panel, $user)]);
    }
}
