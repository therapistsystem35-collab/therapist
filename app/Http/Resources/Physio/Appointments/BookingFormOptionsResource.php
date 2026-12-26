<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Appointments;

use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Support\AppointmentBookingComposer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * The pickers of a booking modal (calendar and patient chain): clinic locations, the default one,
 * whether a clinic booking must name one, durations and types. Merged into the page answer.
 */
final class BookingFormOptionsResource extends JsonResource
{
    /**
     * Keep array keys: the duration presets are keyed by minutes (30, 45, ...), and Laravel's resource filter
     * would otherwise turn an all-numeric map into a list (the picker then read "0 min", "1 min", ...).
     */
    public bool $preserveKeys = true;

    /**
     * @param  Collection<int, mixed>  $locations  default location first
     */
    public function __construct(Collection $locations, private readonly bool $requiresClinicLocation)
    {
        parent::__construct($locations);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Collection<int, mixed> $locations */
        $locations = $this->resource;

        return [
            'locations' => $locations->map(fn (mixed $location): array => [
                'id' => (string) $location->id,
                'name' => (string) $location->name,
            ])->values()->all(),
            'default_location_id' => AppointmentBookingComposer::defaultLocationId($locations),
            'requires_clinic_location' => $this->requiresClinicLocation,
            'durations' => AppointmentBookingComposer::durationPresetLabels(),
            'types' => AppointmentType::options(),
        ];
    }
}
