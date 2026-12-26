<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Broadcast;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * How many users a broadcast to the chosen audience would reach.
 */
final class BroadcastPreviewResource extends JsonResource
{
    /**
     * @return array{count: int}
     */
    public function toArray(Request $request): array
    {
        return ['count' => (int) $this->resource];
    }
}
