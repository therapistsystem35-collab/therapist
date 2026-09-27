<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RejectContactHoneypot
{
    private const string GENERIC_SUCCESS = 'Thanks for reaching out. We’ll be in touch soon.';

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->filled('website')) {
            return redirect()
                ->route('contact.show')
                ->with('contact_success', self::GENERIC_SUCCESS);
        }

        return $next($request);
    }
}
