<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Domains\Users\Models\User;
use App\Domains\Users\Requests\UpdateLocaleRules;
use App\Http\Resources\MutationResultResource;
use App\Support\Localization\PublicLocale;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

/**
 * PUT /api/locale: writes the tl_locale cookie (encrypted, so only the server can set it).
 * The cookie is attached with withCookie: on /api, queued cookies are only flushed inside
 * Sanctum's stateful pipeline.
 */
final class LocaleController
{
    public function __invoke(Request $request): JsonResponse
    {
        abort_unless($request->user() instanceof User, 401);

        $validated = $request->validate(UpdateLocaleRules::rules());
        $locale = PublicLocale::normalize((string) $validated['locale']);
        $attributes = PublicLocale::cookieAttributes($locale);

        $cookie = Cookie::make(
            $attributes['name'],
            $attributes['value'],
            $attributes['minutes'],
            $attributes['path'],
            $attributes['domain'],
            $attributes['secure'],
            $attributes['httpOnly'],
            $attributes['raw'],
            $attributes['sameSite'],
        );

        return MutationResultResource::of(['locale' => $locale])->withCookie($cookie);
    }
}
