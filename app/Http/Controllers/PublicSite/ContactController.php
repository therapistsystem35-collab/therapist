<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicSite;

use App\Core\Logging\LogRedactor;
use App\Domains\PublicIntake\Submissions\DTO\ContactSubmissionData;
use App\Domains\PublicIntake\Submissions\Enums\ContactEnquiryType;
use App\Domains\PublicIntake\Submissions\Services\ContactSubmissionService;
use App\Domains\PublicIntake\Submissions\Support\ContactPageData;
use App\Http\Requests\PublicSite\ContactSubmissionRequest;
use App\Support\Localization\PublicLocale;
use App\Support\Localization\PublicTranslator;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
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

    public function show(Request $request, ContactPageData $pageData): View
    {
        return view('public.contact', $pageData->make($request));
    }

    public function store(
        ContactSubmissionRequest $request,
        ContactSubmissionService $contactSubmissionService,
    ): RedirectResponse {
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

        return redirect()
            ->route('contact.show', ['locale' => $locale], status: 303)
            ->with('contact_success', PublicTranslator::trans('marketing.contact.success_message', locale: $locale));
    }
}
