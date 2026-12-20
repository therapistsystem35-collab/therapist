<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\Exercises\Interface\Services\IExerciseFrameExtractor;
use App\Domains\Exercises\Interface\Services\IExerciseGifConverter;
use App\Domains\Exercises\Listeners\RevokeShareTokenOnSessionExerciseRemovingListener;
use App\Domains\Exercises\Services\ImagickExerciseFrameExtractor;
use App\Domains\Exercises\Services\ImagickExerciseGifConverter;
use App\Domains\Sessions\Events\SessionExerciseRemoving;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class ExercisesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(IExerciseFrameExtractor::class, ImagickExerciseFrameExtractor::class);
        $this->app->bind(IExerciseGifConverter::class, ImagickExerciseGifConverter::class);
    }

    public function boot(): void
    {
        Event::listen(SessionExerciseRemoving::class, RevokeShareTokenOnSessionExerciseRemovingListener::class);

        // Public play page, its picture and its download: one budget per IP. The throttle runs outside
        // the route's own middleware, so its 429 carries the noindex header itself.
        RateLimiter::for('exercise-share', static function (Request $request): Limit {
            return Limit::perMinute(60)
                ->by('exercise-share:'.hash('sha256', (string) $request->ip()))
                ->response(static fn (Request $limited, array $headers) => response('Too many requests. Please try again in a minute.', 429, $headers + [
                    'Content-Type' => 'text/plain; charset=UTF-8',
                    'X-Robots-Tag' => 'noindex, nofollow',
                    'Referrer-Policy' => 'no-referrer',
                ]));
        });
    }
}
