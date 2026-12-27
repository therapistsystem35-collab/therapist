<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Settings;

use App\Core\Support\EncryptedId;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Support\ClinicLocationLinkResolver;
use Illuminate\Support\Collection;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** One practice location in the settings; blank fields are ''. */
#[MapOutputName(SnakeCaseMapper::class)]
final class SettingsLocationData extends Data
{
    public function __construct(
        public string $id,
        public string $name,
        public string $address,
        public string $phone,
        public string $mapsUrl,
        public string $latitude,
        public string $longitude,
        public bool $isDefault,
        /** The map link patients see. */
        public ?string $mapUrl,
    ) {}

    /**
     * The default location first.
     *
     * @param  Collection<int, TherapistLocation>  $locations
     * @return list<self>
     */
    public static function forLocations(Collection $locations): array
    {
        $links = app(ClinicLocationLinkResolver::class);

        return $locations
            ->sortByDesc('is_default')
            ->values()
            ->map(static fn (TherapistLocation $location): self => new self(
                id: EncryptedId::encode((int) $location->id),
                name: (string) $location->name,
                address: (string) ($location->address ?? ''),
                phone: (string) ($location->phone ?? ''),
                mapsUrl: (string) ($location->maps_url ?? ''),
                latitude: (string) ($location->latitude ?? ''),
                longitude: (string) ($location->longitude ?? ''),
                isDefault: (bool) $location->is_default,
                mapUrl: $links->patientFacingUrl($location),
            ))
            ->all();
    }
}
