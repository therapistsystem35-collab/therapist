<?php

declare(strict_types=1);

namespace App\Support\Localization;

use Illuminate\Http\Request;

final class PublicLocaleRoute
{
    /**
     * @param  array<string, mixed>  $parameters
     */
    public static function route(string $name, array $parameters = [], bool $absolute = true): string
    {
        $parameters['locale'] ??= PublicLocale::fromCookie();

        return route($name, $parameters, $absolute);
    }

    public static function home(?Request $request = null): string
    {
        return route('public.home', [
            'locale' => PublicLocale::fromCookie($request),
        ]);
    }

    public static function contact(?Request $request = null): string
    {
        return route('contact.show', [
            'locale' => PublicLocale::fromCookie($request),
        ]);
    }
}
