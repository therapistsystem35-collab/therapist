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
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class TherapistLocationService
{
    public function __construct(
        private readonly TherapistLocationRepository $locationRepository,
    ) {}

    public function allForProfile(int $therapistProfileId): Collection
    {
        return $this->locationRepository->allForProfile($therapistProfileId);
    }

    public function find(int $id): ?TherapistLocation
    {
        return $this->locationRepository->find($id);
    }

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
     * @return array{name: string, address: ?string, phone: ?string, maps_url: ?string}
     */
    private function locationPayload(TherapistLocationData $data): array
    {
        return [
            'name' => trim($data->name),
            'address' => $this->trimToNull($data->address),
            'phone' => $this->trimToNull($data->phone),
            'maps_url' => $this->trimToNull($data->mapsUrl),
        ];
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
