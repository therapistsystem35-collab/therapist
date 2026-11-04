<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicSite;

use App\Core\Logging\LogRedactor;
use App\Core\Render\SitePage;
use App\Domains\PublicIntake\Submissions\DTO\ContactSubmissionData;
use App\Domains\PublicIntake\Submissions\Enums\ContactEnquiryType;
use App\Domains\PublicIntake\Submissions\Services\ContactSubmissionService;
use App\Domains\PublicIntake\Submissions\Support\ContactFormProtection;
use App\Http\Requests\PublicSite\ContactSubmissionRequest;
use App\Http\Resources\Site\Marketing\ContactPageProps;
use App\Http\Resources\Site\Marketing\MarketingSeo;
use App\Http\Resources\Site\SiteChromeResource;
use App\Support\Localization\PublicLocale;
use App\Support\Localization\PublicTranslator;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Throwable;

final class ContactController extends Controller
{
    public static function rateLimitMessage(?string $locale = null): string
    {
        return PublicTranslator::trans('marketing.contact.rate_limit_message', locale: $locale);
    }

    public static function sendFailureMessage(?string $locale = null): string
    {
        return PublicTranslator::trans('marketing.contact.failure_message', [
            'email' => (string) config('contact.to_email'),
        ], $locale);
    }

    public function show(Request $request): Response
    {
        return self::page($request);
    }

    /**
     * The React contact page, never cached (one-time form token, flash, old input).
     * The contact rate limiter answers with it too, as a 429 with the limit message.
     *
     * @param  array<string, mixed>  $formValues
     */
    public static function page(Request $request, array $formValues = [], ?string $contactError = null, int $status = 200): Response
    {
        $locale = PublicLocale::normalize((string) $request->route('locale'));

        return SitePage::make('marketing.contact', [
            'chrome' => SiteChromeResource::forRequest($request, $locale, 'contact'),
            'seo' => MarketingSeo::for($locale, 'contact'),
            'form' => ContactPageProps::make($request, $locale, $formValues, $contactError),
        ], $status, cache: false);
    }

    public function store(
        ContactSubmissionRequest $request,
        ContactSubmissionService $contactSubmissionService,
        ContactFormProtection $protection,
    ): RedirectResponse|JsonResponse {
        $validated = $request->validated();
        $userAgent = $request->userAgent();
        $locale = PublicLocale::normalize((string) $request->route('locale'));

        try {
            $contactSubmissionService->submit(new ContactSubmissionData(
                name: $validated['name'],
                email: $validated['email'],
                phone: $validated['phone'] ?? null,
                enquiryType: ContactEnquiryType::from($validated['enquiry_type']),
                subject: $validated['subject'],
                message: $validated['message'],
                submittedAt: CarbonImmutable::now(),
                ipAddress: $request->ip(),
                userAgent: $userAgent !== null ? mb_substr($userAgent, 0, 255) : null,
            ));
        } catch (Throwable $exception) {
            Log::error('contact.submission_persistence_failed', [
                'exception_type' => $exception::class,
                'message' => LogRedactor::maskSensitiveSubstrings($exception::class),
            ]);

            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => self::sendFailureMessage($locale)], 500);
            }

            return redirect()
                ->route('contact.show', ['locale' => $locale], status: 303)
                ->withInput($request->safe()->only([
                    'name',
                    'email',
                    'phone',
                    'enquiry_type',
                    'subject',
                    'message',
                ]))
                ->with('contact_error', self::sendFailureMessage($locale));
        }

        $success = PublicTranslator::trans('marketing.contact.success_message', locale: $locale);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $success, 'token' => $protection->issue($request)]);
        }

        return redirect()
            ->route('contact.show', ['locale' => $locale], status: 303)
            ->with('contact_success', $success);
    }
}
