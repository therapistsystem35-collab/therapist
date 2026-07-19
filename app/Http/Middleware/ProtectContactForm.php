<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domains\Contact\Support\ContactFormProtection;
use Closure;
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
            return $this->neutralResponse();
        }

        $token = $request->input('_contact_token', '');

        if (! is_string($token) || ! $this->protection->verifyAndConsume($request, $token)) {
            return $this->neutralResponse();
        }

        return $next($request);
    }

    private function neutralResponse(): RedirectResponse
    {
        return redirect()->route('contact.show', status: 303);
    }
}
