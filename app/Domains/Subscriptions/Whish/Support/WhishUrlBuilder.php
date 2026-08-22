<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Whish\Support;

final class WhishUrlBuilder
{
    public static function publicBaseUrl(): string
    {
        $override = trim((string) config('services.whish.public_base_url', ''));

        if ($override !== '') {
            return rtrim($override, '/');
        }

        return rtrim((string) config('app.url'), '/');
    }

    public static function successCallbackUrl(string $externalId): string
    {
        return self::publicBaseUrl().'/whish/callback/success?'.http_build_query([
            'externalId' => $externalId,
        ]);
    }

    public static function failureCallbackUrl(string $externalId): string
    {
        return self::publicBaseUrl().'/whish/callback/failure?'.http_build_query([
            'externalId' => $externalId,
        ]);
    }

    public static function successRedirectUrl(string $externalId): string
    {
        return self::publicBaseUrl().'/whish/redirect/success?'.http_build_query([
            'externalId' => $externalId,
        ]);
    }

    public static function failureRedirectUrl(string $externalId): string
    {
        return self::publicBaseUrl().'/whish/redirect/failure?'.http_build_query([
            'externalId' => $externalId,
        ]);
    }
}
