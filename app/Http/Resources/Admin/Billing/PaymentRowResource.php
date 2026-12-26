<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Billing;

use App\Core\Support\EncryptedId;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One row of the admin payments table: a PaymentTableRowFormatter::formatAdminRow() array with its ids encrypted.
 */
final class PaymentRowResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array<string, mixed> $row */
        $row = $this->resource;
        $profileId = $row['therapist_profile_id'] ?? null;
        unset($row['therapist_profile_id']);

        return [
            ...$row,
            'id' => EncryptedId::encode((int) $row['id']),
            'therapist_id' => $profileId !== null ? EncryptedId::encode((int) $profileId) : null,
        ];
    }
}
