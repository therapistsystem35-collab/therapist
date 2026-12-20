<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Broadcast;

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One recipient suggestion of the specific-user audience (NotificationService::searchBroadcastUsers row).
 */
final class BroadcastUserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array<string, mixed> $row */
        $row = $this->resource;

        return [
            'id' => EncryptedId::encode((int) $row['id']),
            'name' => $row['name'],
            'role' => $row['role'],
            'phone' => $row['phone'],
            'phone_display' => app(PhoneDisplayFormatter::class)->format($row['phone']),
            'email' => $row['email'],
        ];
    }
}
