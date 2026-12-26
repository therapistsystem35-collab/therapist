<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Patients;

use App\Core\Support\EncryptedId;
use App\Domains\Patients\DTO\Patient\RecentPatientData;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One of the therapist's recently opened patients (RecentPatientsService), with a freshly
 * encrypted id for the profile link.
 *
 * @mixin RecentPatientData
 */
final class RecentPatientResource extends JsonResource
{
    /**
     * @return array{id: string, name: string, initials: string, file_no: string|null}
     */
    public function toArray(Request $request): array
    {
        /** @var RecentPatientData $patient */
        $patient = $this->resource;

        return [
            'id' => EncryptedId::encode($patient->id),
            'name' => $patient->displayName,
            'initials' => $patient->initials,
            'file_no' => $patient->fileNo,
        ];
    }
}
