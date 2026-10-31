<?php

declare(strict_types=1);

namespace App\Core\Auth\Responses;

use Illuminate\Http\JsonResponse;
use Laravel\Fortify\Contracts\LogoutResponse as LogoutResponseContract;
use Symfony\Component\HttpFoundation\Response;

final class LogoutResponse implements LogoutResponseContract
{
    public function toResponse($request): Response
    {
        if ($request->expectsJson()) {
            return new JsonResponse([
                'ok' => true,
                'redirect' => '/login',
            ]);
        }

        return redirect('/login');
    }
}
