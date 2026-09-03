<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Actions;

use App\Domains\Therapists\DTO\TherapistLocationData;
use App\Domains\Therapists\Interface\Services\ITherapistLocationService;
use App\Domains\Therapists\Models\TherapistLocation;

class CreateTherapistLocationAction
{
    public function __construct(
        private readonly ITherapistLocationService $service,
    ) {}

    public function execute(int $therapistProfileId, TherapistLocationData $data): TherapistLocation
    {
        return $this->service->create(
            $therapistProfileId,
            new TherapistLocationData(
                name: trim($data->name),
                address: $data->address,
                phone: $data->phone,
                isDefault: $data->isDefault,
                mapsUrl: $data->mapsUrl,
            ),
        );
    }
}
