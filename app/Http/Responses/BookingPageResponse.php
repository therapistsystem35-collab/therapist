<?php

declare(strict_types=1);

namespace App\Http\Responses;

use App\Domains\Booking\Enums\BookingScreen;
use App\Domains\Booking\Presentation\BookingScreenData;
use App\Http\Controllers\Spa\SpaController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * One public booking screen: the JSON of BookingScreenData for the React booking pages, or, for a
 * browser opening the URL, the React host document with that same JSON embedded.
 */
final class BookingPageResponse
{
    /**
     * @param  array<string, mixed>  $data
     */
    public static function make(BookingScreen $screen, array $data, int $status = 200): Response|JsonResponse
    {
        $payload = BookingScreenData::payload($screen, $data);

        if (request()->expectsJson()) {
            return response()->json($payload, $status);
        }

        return app(SpaController::class)->booking($payload)->setStatusCode($status);
    }
}
