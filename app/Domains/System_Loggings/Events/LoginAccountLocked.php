<?php

declare(strict_types=1);

namespace App\Domains\System_Loggings\Events;

use Carbon\Carbon;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

final class LoginAccountLocked
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public int $userId,
        public string $email,
        public Carbon $lockedUntil,
        public int $lockDurationMinutes,
        public int $attempts,
    ) {}
}
