<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Broadcast;

use Spatie\LaravelData\Data;

/** POST /api/admin/notifications/broadcast/preview: how many users the broadcast would reach. */
final class BroadcastPreviewData extends Data
{
    public function __construct(
        public int $count,
    ) {}
}
