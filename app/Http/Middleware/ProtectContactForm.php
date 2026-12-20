<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domains\PublicIntake\Submissions\Support\ContactFormProtection;
use App\Support\Localization\PublicLocale;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ProtectContactForm
{
    public function __construct(
        private readonly ContactFormProtection $protection,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $honeypot = $request->input('website', '');

        if ($honeypot !== null && (! is_string($honeypot) || trim($honeypot) !== '')) {
            return $this->neutralResponse($request);
        }

        $token = $request->input('_contact_token', '');

        if (! is_string($token) || ! $this->protection->verifyAndConsume($request, $token)) {
            return $this->neutralResponse($request);
        }

        return $next($request);
    }

    /** The same answer for a bot and an expired token: reload the form (JSON clients reload it themselves). */
    private function neutralResponse(Request $request): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['ok' => false, 'reload' => true]);
        }

        return redirect()->route('contact.show', [
            'locale' => PublicLocale::normalize((string) $request->route('locale')),
        ], status: 303);
    }
}
