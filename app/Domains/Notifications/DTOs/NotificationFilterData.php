<?php

declare(strict_types=1);

namespace App\Domains\Notifications\DTOs;

final readonly class NotificationFilterData
{
    public function __construct(
        public string $tab = 'all',
        public string $dateRange = 'all_time',
        public ?string $customFrom = null,
        public ?string $customTo = null,
        public ?string $search = null,
        public int $limit = 50,
        public int $offset = 0,
    ) {}
}
