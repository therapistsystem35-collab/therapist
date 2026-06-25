<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Contracts;

use App\Domains\Notifications\Enums\NotificationType;

interface NotifiableEvent
{
    public function getType(): NotificationType;

    public function getContextUserId(): int;

    public function getFromUserId(): int;

    /**
     * @return array<string, mixed>
     */
    public function getPayload(): array;
}
