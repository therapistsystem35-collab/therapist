<?php

declare(strict_types=1);

namespace App\Domains\Notifications\DTOs;

use App\Domains\Notifications\Enums\BroadcastAudience;

final readonly class BroadcastNotificationData
{
    /**
     * @param  list<int>  $specificUserIds  Empty unless audience is SpecificUser.
     */
    public function __construct(
        public BroadcastAudience $audience,
        public string $title,
        public string $message,
        public int $actorUserId,
        public array $specificUserIds = [],
        public ?int $subscriptionPlanId = null,
    ) {}
}
