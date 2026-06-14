<?php

declare(strict_types=1);

namespace App\Core\Auth\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class LoginIdempotency
{
    /**
     * Determine whether the current login submission is a duplicate attempt.
     */
    public static function isDuplicate(Request $request): bool
    {
        $email = mb_strtolower((string) $request->input('email'));
        $password = (string) $request->input('password');
        $ip = (string) $request->ip();
        $csrfToken = (string) $request->input('_token');

        $fingerprint = hash('sha256', $email.'|'.$password.'|'.$ip.'|'.$csrfToken);
        $cacheKey = 'login_idempotency:'.$fingerprint;

        if (Cache::store('database')->has($cacheKey)) {
            return true;
        }

        Cache::store('database')->put($cacheKey, true, now()->addSeconds(10));

        return false;
    }
}
