<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Models\GuardianPatient;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** The active guardians of one patient. */
final class PatientGuardiansResource extends JsonResource
{
    /**
     * @return list<array{id: string, name: string, phone: string, relationship: string}>
     */
    public function toArray(Request $request): array
    {
        /** @var Collection<int, GuardianPatient> $links */
        $links = $this->resource;

        return $links->map(static fn (GuardianPatient $link): array => [
            'id' => EncryptedId::encode((int) $link->id),
            'name' => (string) $link->guardianUser?->fullName(),
            'phone' => (string) $link->guardianUser?->phone,
            'relationship' => (string) $link->relationship,
        ])->values()->all();
    }
}
