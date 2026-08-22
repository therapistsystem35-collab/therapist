<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\WaitingList\Repositories\Contracts\IWaitingListEntryRepository;
use App\Domains\WaitingList\Repositories\WaitingListEntryRepository;
use App\Domains\WaitingList\Services\Contracts\IWaitingListService;
use App\Domains\WaitingList\Services\WaitingListService;
use App\Http\Controllers\PublicSite\WaitingListController;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class WaitingListServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(IWaitingListEntryRepository::class, WaitingListEntryRepository::class);
        $this->app->bind(IWaitingListService::class, WaitingListService::class);
    }

    public function boot(): void
    {
        // Abuse guard only — one successful join per IP is enforced by unique ip_address.
        RateLimiter::for('waiting-list', function (Request $request): Limit {
            $ipKey = hash('sha256', (string) $request->ip());

            return Limit::perHour(10)
                ->by('waiting-list-attempts:'.$ipKey)
                ->response(function (Request $limitedRequest, array $headers) {
                    if ($limitedRequest->expectsJson()) {
                        return response()
                            ->json([
                                'ok' => false,
                                'message' => WaitingListController::RATE_LIMIT_MESSAGE,
                            ], 429)
                            ->withHeaders($headers);
                    }

                    $locale = app()->getLocale();
                    if (! in_array($locale, ['en', 'ar'], true)) {
                        $locale = 'en';
                    }

                    return redirect()
                        ->to(route('public.home', ['locale' => $locale]).'#waiting-list')
                        ->withInput($limitedRequest->only(['full_name', 'phone', 'email']))
                        ->with('waiting_list_error', WaitingListController::RATE_LIMIT_MESSAGE)
                        ->withHeaders($headers);
                });
        });
    }
}
