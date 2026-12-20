<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** The active guardians of one patient. */
final class PatientGuardiansResource extends JsonResource
{
    /**
     * `phone` is the stored number; `phone_display` is the same number grouped for reading, as the profile's own phone.
     *
     * @return list<array{id: string, name: string, first_name: string, last_name: string, phone: string, phone_display: string, relationship: string}>
     */
    public function toArray(Request $request): array
    {
        /** @var Collection<int, GuardianPatient> $links */
        $links = $this->resource;
        $formatter = app(PhoneDisplayFormatter::class);

        return $links->map(static fn (GuardianPatient $link): array => [
            'id' => EncryptedId::encode((int) $link->id),
            'name' => (string) $link->guardianUser?->fullName(),
            'first_name' => (string) $link->guardianUser?->first_name,
            'last_name' => (string) $link->guardianUser?->last_name,
            'phone' => (string) $link->guardianUser?->phone,
            'phone_display' => $formatter->format($link->guardianUser?->phone),
            'relationship' => (string) $link->relationship,
        ])->values()->all();
    }
}
