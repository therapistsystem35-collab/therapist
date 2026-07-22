<?php

declare(strict_types=1);

namespace App\Domains\Appointments\DTO;

final readonly class AppointmentReminderRecipientData
{
    public function __construct(
        public string $phone,
        public string $recipientName,
        public string $recipientKind,
        public int $recipientUserId,
    ) {}
}
