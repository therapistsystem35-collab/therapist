<?php

declare(strict_types=1);

namespace App\Core\Auth\Support;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * JSON body for POST /login when the client expects JSON (the React login page).
 * Other clients keep the redirect responses; this only shapes the same outcomes.
 */
final class LoginSpaResponse
{
    public static function redirectTo(Request $request, string $target): JsonResponse
    {
        return response()->json([
            'redirect' => self::sameHostPath($request, $target),
        ]);
    }

    /**
     * @param  array{blocked: bool, seconds_remaining: int, message: string}|null  $lockout
     */
    public static function banner(string $message, ?array $lockout = null): JsonResponse
    {
        $body = ['message' => $message];

        if ($lockout !== null) {
            $body['lockout'] = $lockout;
        }

        return response()->json($body, 422);
    }

    /**
     * @param  array{blocked: bool, seconds_remaining: int, message: string}|null  $lockout
     */
    public static function field(string $field, string $message, ?array $lockout = null): JsonResponse
    {
        $body = [
            'message' => $message,
            'errors' => [
                $field => [$message],
            ],
        ];

        if ($lockout !== null) {
            $body['lockout'] = $lockout;
        }

        return response()->json($body, 422);
    }

    /**
     * @param  array<string, mixed>|null  $flash
     * @return array{blocked: bool, seconds_remaining: int, message: string}|null
     */
    public static function lockoutFromFlash(?array $flash, string $message): ?array
    {
        if ($flash === null) {
            return null;
        }

        return [
            'blocked' => (bool) ($flash['blocked'] ?? false),
            'seconds_remaining' => (int) ($flash['seconds_remaining'] ?? 0),
            'message' => (string) ($flash['message'] ?? $message),
        ];
    }

    /**
     * Keep a same-host absolute URL as a path so the browser stays on this app.
     */
    private static function sameHostPath(Request $request, string $target): string
    {
        $parts = parse_url($target);

        if ($parts === false) {
            return $target;
        }

        if (isset($parts['host']) && $parts['host'] !== $request->getHost()) {
            return $target;
        }

        $path = $parts['path'] ?? '/';
        $query = isset($parts['query']) ? '?'.$parts['query'] : '';

        return $path.$query;
    }
}
