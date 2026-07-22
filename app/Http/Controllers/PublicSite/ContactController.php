<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicSite;

use App\Core\Logging\LogRedactor;
use App\Domains\Contact\Actions\SubmitContactFormAction;
use App\Domains\Contact\DTOs\ContactSubmissionData;
use App\Domains\Contact\Enums\ContactEnquiryType;
use App\Domains\Contact\Support\ContactPageData;
use App\Http\Requests\PublicSite\ContactSubmissionRequest;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Throwable;

final class ContactController extends Controller
{
    public const RATE_LIMIT_MESSAGE = 'Too many contact requests have been submitted. Please wait before trying again, or email us directly.';

    public static function sendFailureMessage(): string
    {
        return 'We couldn’t send your message right now. Please try again, or email us directly at '
            .config('contact.to_email').'.';
    }

    public function show(Request $request, ContactPageData $pageData): View
    {
        return view('public.contact', $pageData->make($request));
    }

    public function store(
        ContactSubmissionRequest $request,
        SubmitContactFormAction $submitContactForm,
    ): RedirectResponse {
        $validated = $request->validated();
        $userAgent = $request->userAgent();

        try {
            $submitContactForm->execute(new ContactSubmissionData(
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
                'message' => LogRedactor::maskSensitiveSubstrings($exception->getMessage()),
            ]);

            return redirect()
                ->route('contact.show', status: 303)
                ->withInput($request->safe()->only([
                    'name',
                    'email',
                    'phone',
                    'enquiry_type',
                    'subject',
                    'message',
                ]))
                ->with('contact_error', self::sendFailureMessage());
        }

        return redirect()
            ->route('contact.show', status: 303)
            ->with('contact_success', 'Thank you. Your message has been received by the TheraLink team.');
    }
}
