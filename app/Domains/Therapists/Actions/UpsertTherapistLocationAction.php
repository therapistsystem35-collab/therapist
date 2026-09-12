<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Actions;

use App\Domains\Therapists\DTO\TherapistLocationData;
use App\Domains\Therapists\DTO\UpsertTherapistLocationData;
use App\Domains\Therapists\DTO\UpsertTherapistLocationResult;
use App\Domains\Therapists\Interface\Services\ITherapistLocationService;
use Illuminate\Database\Eloquent\ModelNotFoundException;

final class UpsertTherapistLocationAction
{
    public function __construct(
        private readonly ITherapistLocationService $service,
    ) {}

    public function execute(UpsertTherapistLocationData $data): UpsertTherapistLocationResult
    {
        $locationData = new TherapistLocationData(
            name: trim($data->name),
            address: $data->address,
            phone: $data->phone,
            isDefault: $data->isDefault,
            mapsUrl: $data->mapsUrl,
        );

        if ($data->locationId !== null) {
            $location = $this->service->find($data->locationId);

            if ($location === null || (int) $location->therapist_profile_id !== $data->therapistProfileId) {
                throw new ModelNotFoundException('Location not found.');
            }

            $updated = $this->service->update($location, $locationData);

            return new UpsertTherapistLocationResult(
                location: $updated,
                wasCreated: false,
            );
        }

        $created = $this->service->create($data->therapistProfileId, $locationData);

        return new UpsertTherapistLocationResult(
            location: $created,
            wasCreated: true,
        );
    }
}
