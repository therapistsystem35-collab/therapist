<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Dashboard;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One row of the dashboard "Online accounts" drawer (AdminUserRepository::listOnlineAccountsByIds()).
 */
final class OnlineAccountResource extends JsonResource
{
    /**
     * @return array{name: string, role: string, is_you: bool}
     */
    public function toArray(Request $request): array
    {
        /** @var array<string, mixed> $row */
        $row = $this->resource;

        return [
            'name' => (string) $row['name'],
            'role' => (string) $row['role'],
            'is_you' => (bool) $row['is_you'],
        ];
    }
}
