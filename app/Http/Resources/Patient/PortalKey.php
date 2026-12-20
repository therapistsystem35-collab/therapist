<?php

declare(strict_types=1);

namespace App\Http\Resources\Patient;

use Illuminate\Http\Request;

/** Viewer-specific UI identity across refreshes. Never accepted as an action token. */
final class PortalKey
{
    public static function make(Request $request, string $kind, int $id): string
    {
        $viewer = $request->user()?->getAuthIdentifier();

        return hash_hmac('sha256', "portal|$viewer|$kind|$id", (string) config('app.key'));
    }
}
