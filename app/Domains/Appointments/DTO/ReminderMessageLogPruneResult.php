<?php

declare(strict_types=1);

namespace App\Domains\Appointments\DTO;

final readonly class ReminderMessageLogPruneResult
{
    public function __construct(
        public int $rawCleared,
        public int $messagesDeleted,
        public int $clicksDeleted,
    ) {}
}
