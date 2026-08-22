<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\Contact\Repositories\ContactSubmissionRepository;
use App\Domains\Contact\Repositories\ContactSubmissionReadStatusRepository;
use App\Domains\Contact\Repositories\Contracts\IContactSubmissionRepository;
use App\Domains\Contact\Repositories\Contracts\IContactSubmissionReadStatusRepository;
use App\Domains\Contact\Services\ContactSubmissionAdminService;
use App\Domains\Contact\Services\ContactSubmissionService;
use App\Domains\Contact\Services\Contracts\IContactSubmissionAdminService;
use App\Domains\Contact\Services\Contracts\IContactSubmissionService;
use App\Domains\Contact\Support\ContactPageData;
use App\Http\Controllers\PublicSite\ContactController;
use App\Support\Localization\PublicLocale;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class ContactServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(IContactSubmissionRepository::class, ContactSubmissionRepository::class);
        $this->app->bind(IContactSubmissionReadStatusRepository::class, ContactSubmissionReadStatusRepository::class);
        $this->app->bind(IContactSubmissionAdminService::class, ContactSubmissionAdminService::class);
        $this->app->bind(IContactSubmissionService::class, ContactSubmissionService::class);
    }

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
                $data = app(ContactPageData::class)->make(
                    $limitedRequest,
                    $limitedRequest->all(),
                    ContactController::rateLimitMessage($locale),
                );

                return response()
                    ->view('public.contact', $data, 429)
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
