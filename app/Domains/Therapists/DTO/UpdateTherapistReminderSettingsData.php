<?php

declare(strict_types=1);

namespace App\Domains\Therapists\DTO;

use App\Domains\Therapists\Enums\ReminderMode;

readonly class UpdateTherapistReminderSettingsData
{
    public function __construct(
        public int $therapistUserId,
        public ?string $reminderDisplayName,
        public ReminderMode $reminderMode,
        public ?string $reminderTime = null,
    ) {}
}
