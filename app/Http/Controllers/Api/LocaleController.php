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
 * PUT /api/locale: writes the tl_locale cookie (encrypted, so only the server can set it) and, since v1.8,
 * remembers the choice on the user (`users.locale`), so a queued job, such as the therapist's booking email,
 * can write in the language the user chose with no browser around. The cookie is attached with withCookie: on
 * /api, queued cookies are only flushed inside Sanctum's stateful pipeline.
 */
final class LocaleController
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $validated = $request->validate(UpdateLocaleRules::rules());
        $locale = PublicLocale::normalize((string) $validated['locale']);
        $attributes = PublicLocale::cookieAttributes($locale);

        if ($user->locale !== $locale) {
            $user->forceFill(['locale' => $locale])->save();
        }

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
