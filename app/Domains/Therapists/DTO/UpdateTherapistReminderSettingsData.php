<?php

declare(strict_types=1);

namespace App\Domains\Therapists\DTO;

use App\Domains\Therapists\Enums\ReminderMode;

/**
 * A null reminderMode means the save carries no timing: only the name is
 * written, and no reminder re-arm is triggered.
 */
readonly class UpdateTherapistReminderSettingsData
{
    public function __construct(
        public int $therapistUserId,
        public ?string $reminderDisplayName,
        public ?ReminderMode $reminderMode = null,
        public ?string $reminderTime = null,
    ) {}
}
