<?php

declare(strict_types=1);

namespace App\Http\Responses;

use App\Domains\Booking\Enums\BookingScreen;
use App\Domains\Booking\Presentation\BookingScreenData;
use App\Http\Controllers\Spa\SpaController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * One public booking screen. A JSON client (the React booking pages) gets BookingScreenData.
 * A browser gets the React host document with the same data embedded when
 * `booking.react_pages` is on, and the Blade page otherwise.
 */
final class BookingPageResponse
{
    /**
     * @param  array<string, mixed>  $data
     */
    public static function make(BookingScreen $screen, array $data, int $status = 200): Response|JsonResponse
    {
        if (request()->expectsJson()) {
            return response()->json(BookingScreenData::payload($screen, $data), $status);
        }

        if ((bool) config('booking.react_pages')) {
            return app(SpaController::class)
                ->booking(BookingScreenData::payload($screen, $data))
                ->setStatusCode($status);
        }

        return response()->view($screen->bladeView(), $data, $status);
    }
}
