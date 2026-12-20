<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Settings;

use App\Core\Support\EncryptedId;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Support\ClinicLocationLinkResolver;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * The clinic locations of the Practice tab, default first: `{locations}`. Also the answer of every
 * location write, so the panel can show the refreshed list.
 */
final class SettingsLocationsResource extends JsonResource
{
    /**
     * @param  Collection<int, TherapistLocation>  $locations
     */
    public function __construct(Collection $locations)
    {
        parent::__construct($locations);
    }

    /**
     * @return array{locations: list<array<string, mixed>>}
     */
    public function toArray(Request $request): array
    {
        /** @var Collection<int, TherapistLocation> $locations */
        $locations = $this->resource;

        return ['locations' => self::rows($locations)];
    }

    /**
     * @param  Collection<int, TherapistLocation>  $locations
     * @return list<array<string, mixed>>
     */
    public static function rows(Collection $locations): array
    {
        $links = app(ClinicLocationLinkResolver::class);

        return $locations
            ->sortByDesc('is_default')
            ->values()
            ->map(fn (TherapistLocation $location): array => [
                'id' => EncryptedId::encode((int) $location->id),
                'name' => (string) $location->name,
                'address' => (string) ($location->address ?? ''),
                'phone' => (string) ($location->phone ?? ''),
                'maps_url' => (string) ($location->maps_url ?? ''),
                'latitude' => (string) ($location->latitude ?? ''),
                'longitude' => (string) ($location->longitude ?? ''),
                'is_default' => (bool) $location->is_default,
                'map_url' => $links->patientFacingUrl($location),
            ])
            ->all();
    }
}
