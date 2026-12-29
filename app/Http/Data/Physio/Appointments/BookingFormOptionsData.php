<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Appointments;

use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Support\AppointmentBookingComposer;
use Illuminate\Support\Collection;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The pickers of a physio booking modal: clinic locations (default first), session lengths and types. */
#[MapOutputName(SnakeCaseMapper::class)]
final class BookingFormOptionsData extends Data
{
    /**
     * @param  list<BookingLocationChoiceData>  $locations
     * @param  array<string, string>  $durations  minutes => label, keyed by minutes (30, 45, ...)
     * @param  array<string, string>  $types  type value => label
     */
    public function __construct(
        public array $locations,
        public string $defaultLocationId,
        public bool $requiresClinicLocation,
        public array $durations,
        public array $types,
    ) {}

    /**
     * @param  Collection<int, mixed>  $locations  default location first
     */
    public static function forLocations(Collection $locations, bool $requiresClinicLocation): self
    {
        return new self(
            locations: $locations->map(static fn (mixed $location): BookingLocationChoiceData => new BookingLocationChoiceData(
                id: (string) $location->id,
                name: (string) $location->name,
            ))->values()->all(),
            defaultLocationId: AppointmentBookingComposer::defaultLocationId($locations),
            requiresClinicLocation: $requiresClinicLocation,
            durations: AppointmentBookingComposer::durationPresetLabels(),
            types: AppointmentType::options(),
        );
    }
}
