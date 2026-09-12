<?php

declare(strict_types=1);

namespace App\Domains\Notifications\DTOs;

use App\Domains\Notifications\Enums\NotificationType;

final readonly class CreateNotificationData
{
    public function __construct(
        public NotificationType $type,
        public int $toUserId,
        public int $fromUserId,
        public string $title,
        public string $message,
        public ?array $metadata = null,
    ) {}
}
