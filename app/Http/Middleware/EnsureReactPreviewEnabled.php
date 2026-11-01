<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * React migration preview (Phase 1.5): /next/* exists only while REACT_PREVIEW=true, and never in
 * production (production users see React only after cutover, when the panel paths themselves serve it).
 * Runs before `auth` (see bootstrap/app.php priority list), so a disabled preview is a plain 404.
 *
 * Who may open it is checked after `auth` by SpaController::previewAllowsUser() (REACT_PREVIEW_EMAILS).
 */
final class EnsureReactPreviewEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(self::enabled(), 404);

        return $next($request);
    }

    public static function enabled(): bool
    {
        return (bool) config('theralink.react_preview', false) && ! app()->isProduction();
    }
}
