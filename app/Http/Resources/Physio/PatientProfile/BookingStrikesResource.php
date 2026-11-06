<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\PatientProfile;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A patient's online booking no-shows. `available` is false while online booking is off or the
 * patient has no phone to count against; the card then stays hidden.
 */
final class BookingStrikesResource extends JsonResource
{
    public function __construct(bool $available, int $strikes)
    {
        parent::__construct(['available' => $available, 'strikes' => $available ? $strikes : 0]);
    }

    /**
     * @return array{available: bool, strikes: int}
     */
    public function toArray(Request $request): array
    {
        /** @var array{available: bool, strikes: int} $row */
        $row = $this->resource;

        return $row;
    }
}
