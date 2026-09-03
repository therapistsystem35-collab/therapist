<?php

declare(strict_types=1);

namespace App\Domains\Therapists\DTO;

final readonly class UpdateTherapistReminderDisplayNameData
{
    public function __construct(
        public int $therapistUserId,
        public ?string $reminderDisplayName,
    ) {}
}
