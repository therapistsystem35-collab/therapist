<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

use App\Domains\Booking\Presentation\BookingHeaderData;
use Illuminate\Contracts\View\View;

/**
 * Feeds the header of the Blade booking layout from BookingHeaderData (the JSON gets the same
 * data as `props.header`).
 */
final class BookingHeaderComposer
{
    public function __construct(
        private readonly BookingHeaderData $header,
    ) {}

    public function compose(View $view): void
    {
        $header = $this->header->for($view->getData());

        $view->with([
            'headerMode' => $header['mode'],
            'headerLocation' => $header['location'],
            'headerLocationCount' => $header['locationCount'],
            'headerDirections' => $header['directions'],
            'headerChangeUrl' => $header['changeUrl'],
            'headerPhotoUrl' => $header['photoUrl'],
        ]);
    }
}
