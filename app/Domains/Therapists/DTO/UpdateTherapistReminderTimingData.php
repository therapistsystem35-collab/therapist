<?php

declare(strict_types=1);

namespace App\Domains\Therapists\DTO;

use App\Domains\Therapists\Enums\ReminderMode;

final readonly class UpdateTherapistReminderTimingData
{
    public function __construct(
        public int $therapistUserId,
        public ReminderMode $reminderMode,
        public ?string $reminderTime,
    ) {}
}
