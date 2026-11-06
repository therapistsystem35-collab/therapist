<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Analytics;

use App\Core\Support\EncryptedId;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One therapist suggestion of the analytics filter (TherapistUserSelectRepository::suggestTherapistsForAdminFilter()):
 * the encrypted user id and the name.
 */
final class AnalyticsTherapistOptionResource extends JsonResource
{
    /**
     * @return array{id: string, name: string}
     */
    public function toArray(Request $request): array
    {
        /** @var array<string, mixed> $row */
        $row = $this->resource;

        return [
            'id' => EncryptedId::encode((int) $row['user_id']),
            'name' => (string) ($row['name'] ?? '—'),
        ];
    }
}
