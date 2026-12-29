<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Services;

use App\Domains\Therapists\DTO\TherapistLocationData;
use App\Domains\Therapists\DTO\UpsertTherapistLocationData;
use App\Domains\Therapists\DTO\UpsertTherapistLocationResult;
use App\Domains\Therapists\Exceptions\CannotDeleteDefaultLocationException;
use App\Domains\Therapists\Exceptions\CannotDeleteLastLocationException;
use App\Domains\Therapists\Exceptions\LocationHasFutureAppointmentsException;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Repositories\TherapistLocationRepository;
use App\Domains\Therapists\Support\GoogleMapsUrlParser;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class TherapistLocationService
{
    public function __construct(
        private readonly TherapistLocationRepository $locationRepository,
        private readonly GoogleMapsUrlParser $mapsUrlParser,
    ) {}

    public function allForProfile(int $therapistProfileId): Collection
    {
        return $this->locationRepository->allForProfile($therapistProfileId);
    }

    public function find(int $id): ?TherapistLocation
    {
        return $this->locationRepository->find($id);
    }

    /**
     * @return Collection<int, TherapistLocation>
     */
    public function locationsForTherapistUser(User $therapistUser): Collection
    {
        $therapistUser->loadMissing('therapistProfile.locations');

        return $therapistUser->therapistProfile?->locations ?? new Collection;
    }

    /**
     * Flagged default only (no “first location” fallback).
     * Booking UI defaults use AppointmentBookingComposer::defaultLocationId().
     */
    public function defaultLocationForTherapistUser(User $therapistUser): ?TherapistLocation
    {
        return $this->locationsForTherapistUser($therapistUser)
            ->firstWhere('is_default', true);
    }

    public function upsert(UpsertTherapistLocationData $data): UpsertTherapistLocationResult
    {
        $locationData = new TherapistLocationData(
            name: trim($data->name),
            address: $data->address,
            phone: $data->phone,
            isDefault: $data->isDefault,
            mapsUrl: $data->mapsUrl,
            latitude: $data->latitude,
            longitude: $data->longitude,
        );

        if ($data->locationId !== null) {
            $location = $this->find($data->locationId);

            if ($location === null || (int) $location->therapist_profile_id !== $data->therapistProfileId) {
                throw new ModelNotFoundException('Location not found.');
            }

            $updated = $this->update($location, $locationData);

            return new UpsertTherapistLocationResult(
                location: $updated,
                wasCreated: false,
            );
        }

        $created = $this->create($data->therapistProfileId, $locationData);

        return new UpsertTherapistLocationResult(
            location: $created,
            wasCreated: true,
        );
    }

    public function create(int $therapistProfileId, TherapistLocationData $data): TherapistLocation
    {
        $existingLocations = $this->locationRepository->allForProfile($therapistProfileId);
        $isFirstLocation = $existingLocations->isEmpty();

        $location = $this->locationRepository->create(
            $therapistProfileId,
            [
                ...$this->locationPayload($data),
                'is_default' => $isFirstLocation || $data->isDefault,
            ],
        );

        if (! $isFirstLocation && $data->isDefault) {
            $this->locationRepository->setDefault($location);
        }

        return $location->fresh();
    }

    public function update(TherapistLocation $location, TherapistLocationData $data): TherapistLocation
    {
        $data = $this->withoutStaleLinkDerivedPin($location, $data);

        $location = $this->locationRepository->update(
            $location,
            $this->locationPayload($data),
        );

        if ($data->isDefault && ! $location->is_default) {
            $this->locationRepository->setDefault($location);
        }

        return $location->fresh();
    }

    public function delete(TherapistLocation $location): void
    {
        $locations = $this->locationRepository->allForProfile($location->therapist_profile_id);

        if ($locations->count() <= 1) {
            throw new CannotDeleteLastLocationException;
        }

        if ($this->locationRepository->hasFutureAppointments($location)) {
            throw new LocationHasFutureAppointmentsException;
        }

        if ($location->is_default) {
            throw new CannotDeleteDefaultLocationException;
        }

        $this->locationRepository->delete($location);
    }

    public function setDefault(TherapistLocation $location): TherapistLocation
    {
        $this->locationRepository->setDefault($location);

        return $location->fresh();
    }

    /**
     * @return array{name: string, address: ?string, phone: ?string, maps_url: ?string, latitude: ?string, longitude: ?string}
     */
    private function locationPayload(TherapistLocationData $data): array
    {
        $mapsUrl = $this->trimToNull($data->mapsUrl);
        [$latitude, $longitude] = $this->coordinatesFor($data, $mapsUrl);

        return [
            'name' => trim($data->name),
            'address' => $this->trimToNull($data->address),
            'phone' => $this->trimToNull($data->phone),
            'maps_url' => $mapsUrl,
            'latitude' => $latitude,
            'longitude' => $longitude,
        ];
    }

    /**
     * Coordinates the therapist sent (captured with the location button, or
     * kept from an earlier save) are written as given. The link is only parsed
     * when no coordinates came in, so a parsed pin can never overwrite a
     * captured one. Parsing is best-effort: on failure the link is still
     * stored and the coordinates stay empty.
     *
     * @return array{0: ?string, 1: ?string}
     */
    private function coordinatesFor(TherapistLocationData $data, ?string $mapsUrl): array
    {
        $latitude = $this->trimToNull($data->latitude);
        $longitude = $this->trimToNull($data->longitude);

        if ($latitude !== null && $longitude !== null) {
            return [$latitude, $longitude];
        }

        if ($mapsUrl === null) {
            return [null, null];
        }

        $parsed = $this->mapsUrlParser->parse($mapsUrl);

        return $parsed->wasParsed
            ? [$parsed->latitude, $parsed->longitude]
            : [null, null];
    }

    /**
     * When the link changes, a pin that was parsed from the old link is stale
     * and should follow the new link instead. There is no stored record of
     * where a pin came from, so it is inferred: if the old link parses to
     * exactly the stored pin, the pin was link-derived. Anything else (a
     * captured pin, a pin captured again in this edit, an old link that no
     * longer parses) is kept as is.
     */
    private function withoutStaleLinkDerivedPin(TherapistLocation $location, TherapistLocationData $data): TherapistLocationData
    {
        $oldLink = $this->trimToNull($location->maps_url);
        $storedPin = $this->normalisedPin($location->latitude, $location->longitude);

        if ($oldLink === null
            || $storedPin === null
            || $oldLink === $this->trimToNull($data->mapsUrl)
            || $this->normalisedPin($data->latitude, $data->longitude) !== $storedPin) {
            return $data;
        }

        $parsedOld = $this->mapsUrlParser->parse($oldLink);

        if (! $parsedOld->wasParsed
            || $this->normalisedPin($parsedOld->latitude, $parsedOld->longitude) !== $storedPin) {
            return $data;
        }

        return new TherapistLocationData(
            name: $data->name,
            address: $data->address,
            phone: $data->phone,
            isDefault: $data->isDefault,
            mapsUrl: $data->mapsUrl,
        );
    }

    private function normalisedPin(mixed $latitude, mixed $longitude): ?string
    {
        $lat = trim((string) ($latitude ?? ''));
        $lng = trim((string) ($longitude ?? ''));

        if (! is_numeric($lat) || ! is_numeric($lng)) {
            return null;
        }

        return number_format((float) $lat, 7, '.', '').','.number_format((float) $lng, 7, '.', '');
    }

    private function trimToNull(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
