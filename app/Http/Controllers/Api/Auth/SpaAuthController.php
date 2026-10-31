<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Auth;

use App\Core\Auth\Responses\LoginResponse;
use App\Domains\Users\Models\User;
use App\Http\Resources\Api\AuthUserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * SPA session probe only. Login/logout use Fortify (`POST /login`, `POST /logout`).
 */
final class SpaAuthController extends Controller
{
    public function session(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        return response()->json([
            'user' => AuthUserResource::make($user)->resolve(),
            'home' => LoginResponse::spaHomeForUser($user),
        ]);
    }
}
