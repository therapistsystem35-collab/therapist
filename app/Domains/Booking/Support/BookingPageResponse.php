<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

use App\Domains\Booking\Enums\BookingScreen;
use App\Domains\Booking\Presentation\BookingScreenData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * A JSON client (the React booking pages) gets the screen's data from BookingScreenData.
 * Browsers still get the Blade page until the React pages take over.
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

        return response()->view($screen->bladeView(), $data, $status);
    }
}
