<?php

declare(strict_types=1);

namespace App\Core\Auth\Support;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shared HTML/JSON rejection after a session was opened then rejected.
 */
final class LoginRejection
{
    public static function abort(
        Request $request,
        string $message,
        int $status = 403,
        bool $withEmailInput = true,
    ): Response {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->expectsJson()) {
            return new JsonResponse([
                'message' => $message,
                'errors' => [
                    'email' => [$message],
                ],
            ], $status);
        }

        $redirect = redirect('/login')->with('error', $message);

        if ($withEmailInput) {
            $redirect->withInput($request->only('email'));
        }

        return $redirect;
    }
}
