<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Events\System;

use App\Domains\Notifications\Contracts\NotifiableEvent;
use App\Domains\Notifications\Enums\NotificationType;
use App\Domains\Notifications\Enums\System\SystemNotificationType;

final class TherapistCreationPostCommitFailed implements NotifiableEvent
{
    public function __construct(
        public readonly int $therapistUserId,
        public readonly int $fromUserId,
        public readonly string $therapistName,
        public readonly string $failedStep,
    ) {}

    public function getType(): NotificationType
    {
        return SystemNotificationType::THERAPIST_CREATION_POST_COMMIT_FAILED;
    }

    public function getContextUserId(): int
    {
        return $this->therapistUserId;
    }

    public function getFromUserId(): int
    {
        return $this->fromUserId;
    }

    /**
     * @return array<string, mixed>
     */
    public function getPayload(): array
    {
        return [
            'therapist_name' => $this->therapistName,
            'failed_step' => $this->failedStep,
        ];
    }
}
