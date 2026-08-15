<?php

declare(strict_types=1);

namespace App\Domains\Users\Events;

use App\Domains\Users\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

final class AdminUserUpdated
{
    use Dispatchable;
    use SerializesModels;

    /**
     * @param  array<string, mixed>  $oldValues
     * @param  array<string, mixed>  $newValues
     */
    public function __construct(
        public User $admin,
        public int $actorId,
        public array $oldValues,
        public array $newValues,
    ) {}
}
