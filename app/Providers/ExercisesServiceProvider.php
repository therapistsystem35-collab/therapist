<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\Exercises\Interface\Repositories\IExerciseProgramRepository;
use App\Domains\Exercises\Interface\Repositories\IExerciseShareRepository;
use App\Domains\Exercises\Interface\Repositories\IExerciseVisibilityRepository;
use App\Domains\Exercises\Interface\Services\IExerciseFrameExtractor;
use App\Domains\Exercises\Interface\Services\IExerciseGifConverter;
use App\Domains\Exercises\Interface\Services\IExerciseProgramMediaService;
use App\Domains\Exercises\Interface\Services\IExerciseProgramService;
use App\Domains\Exercises\Interface\Services\IExerciseShareMediaService;
use App\Domains\Exercises\Interface\Services\IExerciseShareService;
use App\Domains\Exercises\Interface\Services\IExerciseVisibilityService;
use App\Domains\Exercises\Listeners\RevokeShareTokenOnSessionExerciseRemovingListener;
use App\Domains\Exercises\Repositories\ExerciseProgramRepository;
use App\Domains\Exercises\Repositories\ExerciseShareRepository;
use App\Domains\Exercises\Repositories\ExerciseVisibilityRepository;
use App\Domains\Exercises\Services\ExerciseProgramMediaService;
use App\Domains\Exercises\Services\ExerciseProgramService;
use App\Domains\Exercises\Services\ExerciseShareMediaService;
use App\Domains\Exercises\Services\ExerciseShareService;
use App\Domains\Exercises\Services\ExerciseVisibilityService;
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
        $this->app->bind(IExerciseVisibilityRepository::class, ExerciseVisibilityRepository::class);
        $this->app->bind(IExerciseVisibilityService::class, ExerciseVisibilityService::class);
        $this->app->bind(IExerciseProgramRepository::class, ExerciseProgramRepository::class);
        $this->app->bind(IExerciseFrameExtractor::class, ImagickExerciseFrameExtractor::class);
        $this->app->bind(IExerciseProgramMediaService::class, ExerciseProgramMediaService::class);
        $this->app->bind(IExerciseProgramService::class, ExerciseProgramService::class);
        $this->app->bind(IExerciseShareRepository::class, ExerciseShareRepository::class);
        $this->app->bind(IExerciseShareService::class, ExerciseShareService::class);
        $this->app->bind(IExerciseGifConverter::class, ImagickExerciseGifConverter::class);
        $this->app->bind(IExerciseShareMediaService::class, ExerciseShareMediaService::class);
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
