<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicSite;

use App\Core\Security\Actions\VerifyTurnstileTokenAction;
use App\Domains\Contact\Actions\SubmitContactFormAction;
use App\Domains\Contact\DTOs\ContactSubmissionData;
use App\Http\Requests\PublicSite\ContactSubmissionRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class ContactController extends Controller
{
    public function show(): View
    {
        return view('public.contact');
    }

    public function store(
        ContactSubmissionRequest $request,
        VerifyTurnstileTokenAction $verifyTurnstile,
        SubmitContactFormAction $submitContactForm,
    ): RedirectResponse {
        try {
            $verifyTurnstile->execute(
                (string) $request->input('cf-turnstile-response', ''),
                $request->ip(),
            );
        } catch (ValidationException) {
            return back()
                ->withInput()
                ->with('contact_error', VerifyTurnstileTokenAction::GENERIC_FAILURE_MESSAGE);
        }

        $validated = $request->validated();

        $submitContactForm->execute(new ContactSubmissionData(
            name: $validated['name'],
            email: $validated['email'],
            phone: $validated['phone'] ?? null,
            subject: $validated['subject'],
            message: $validated['message'],
            ipAddress: $request->ip(),
            userAgent: substr((string) $request->userAgent(), 0, 255),
        ));

        return redirect()
            ->route('contact.show')
            ->with('contact_success', true);
    }
}
