<?php

declare(strict_types=1);

namespace App\Core\Audit\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

final class LoginAccountBlocked
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public int $userId,
        public string $email,
        public int $attempts,
    ) {}
}
