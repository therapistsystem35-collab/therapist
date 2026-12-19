<?php

declare(strict_types=1);

namespace App\Providers;

use App\Http\Controllers\PublicSite\ContactController;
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
    }
}
