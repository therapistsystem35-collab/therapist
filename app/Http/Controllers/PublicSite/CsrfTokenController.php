<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicSite;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;

final class CsrfTokenController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $response = response()->json(['token' => csrf_token()]);
        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, private');

        return $response;
    }
}
