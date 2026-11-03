<?php

declare(strict_types=1);

namespace App\Providers;

use App\Http\Controllers\PublicSite\ContactController;
use App\Http\Controllers\PublicSite\WaitingListController;
use App\Support\Localization\PublicLocale;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class PublicIntakeServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        RateLimiter::for('contact', function (Request $request): array {
            $submittedEmail = $request->input('email');
            $email = is_string($submittedEmail)
                ? mb_strtolower(trim($submittedEmail))
                : '';
            $emailKey = hash('sha256', $email);
            $ipKey = hash('sha256', (string) $request->ip());

            $response = function (Request $limitedRequest, array $headers) {
                $locale = PublicLocale::normalize((string) $limitedRequest->route('locale'));

                if ($limitedRequest->expectsJson()) {
                    return response()
                        ->json(['ok' => false, 'message' => ContactController::rateLimitMessage($locale)], 429)
                        ->withHeaders($headers);
                }

                return ContactController::page($limitedRequest, $limitedRequest->all(), ContactController::rateLimitMessage($locale), 429)
                    ->withHeaders($headers);
            };

            return [
                Limit::perHour(5)
                    ->by('contact-email:'.$emailKey)
                    ->response($response),
                Limit::perDay(20)
                    ->by('contact-ip:'.$ipKey)
                    ->response($response),
            ];
        });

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
