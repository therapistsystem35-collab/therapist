<?php

declare(strict_types=1);

namespace App\Core\Auth\Middleware;

use App\Domains\Analytics\Admin\Actions\RecordUserActivityHourAction;
use App\Domains\Analytics\Admin\Actions\RecordUserDailyActivityAction;
use App\Domains\Users\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RecordUserLastSeen
{
    private const int THROTTLE_MINUTES = 2;

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User) {
            $seenAt = $user->last_seen_at;

            if ($seenAt === null || $seenAt->lt(now()->subMinutes(self::THROTTLE_MINUTES))) {
                $user->forceFill(['last_seen_at' => now()])->saveQuietly();
                app(RecordUserDailyActivityAction::class)->execute($user);
                app(RecordUserActivityHourAction::class)->execute($user);
            }
        }

        return $next($request);
    }
}
