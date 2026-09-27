<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicSite;

use App\Domains\Contact\Actions\SendContactSubmissionAction;
use App\Http\Requests\PublicSite\ContactSubmissionRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;
use Throwable;

final class ContactController extends Controller
{
    private const string GENERIC_SUCCESS = 'Thanks for reaching out. We’ll be in touch soon.';

    private const string GENERIC_ERROR = 'We couldn’t send your message right now. Please try again later.';

    public function __invoke(
        ContactSubmissionRequest $request,
        SendContactSubmissionAction $action,
    ): RedirectResponse {
        try {
            $action->execute($request->toData());
        } catch (Throwable) {
            return redirect()
                ->route('contact.show')
                ->withInput($request->safe()->only(['name', 'email', 'message']))
                ->with('contact_error', self::GENERIC_ERROR);
        }

        return redirect()
            ->route('contact.show')
            ->with('contact_success', self::GENERIC_SUCCESS);
    }
}
