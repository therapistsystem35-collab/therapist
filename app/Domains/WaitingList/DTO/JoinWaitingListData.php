<?php

declare(strict_types=1);

namespace App\Domains\WaitingList\DTO;

readonly class JoinWaitingListData
{
    public function __construct(
        public string $fullName,
        public string $phone,
        public string $phoneDigits,
        public ?string $email,
        public ?string $ipAddress = null,
    ) {}
}
