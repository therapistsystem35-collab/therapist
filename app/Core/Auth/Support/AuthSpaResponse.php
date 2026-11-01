<?php

declare(strict_types=1);

namespace App\Core\Auth\Support;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

/**
 * The React auth screens post to the existing routes. Browsers keep the redirect.
 * A JSON client gets the same target under /next, plus the flash the next page would have shown.
 */
final class AuthSpaResponse
{
    public static function fromRedirect(RedirectResponse $redirect): JsonResponse|RedirectResponse
    {
        if (! request()->expectsJson()) {
            return $redirect;
        }

        $errors = session('errors');

        return new JsonResponse([
            'redirect' => self::path($redirect->getTargetUrl()),
            'status' => session('status'),
            'error' => session('error'),
            'errors' => is_object($errors) && method_exists($errors, 'getMessages') ? $errors->getMessages() : [],
        ]);
    }

    public static function path(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH);
        $path = is_string($path) && $path !== '' ? $path : '/';
        $query = parse_url($url, PHP_URL_QUERY);
        $mapped = match (true) {
            $path === '/login' => '/next/login',
            $path === '/forgot-password' => '/next/forgot-password',
            $path === '/verify-reset-otp' => '/next/verify-reset-otp',
            $path === '/two-factor-challenge' => '/next/two-factor-challenge',
            str_starts_with($path, '/reset-password/') => '/next'.$path,
            str_starts_with($path, '/activate/') => '/next'.$path,
            default => $path,
        };

        return $mapped.(is_string($query) && $query !== '' ? '?'.$query : '');
    }
}
