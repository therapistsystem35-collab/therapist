<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Events\System;

use App\Domains\Notifications\Contracts\NotifiableEvent;
use App\Domains\Notifications\Contracts\ProvidesNotificationMetadata;
use App\Domains\Notifications\Enums\NotificationType;
use App\Domains\Notifications\Enums\System\SystemNotificationType;

final class PatientLimitReached implements NotifiableEvent, ProvidesNotificationMetadata
{
    public function __construct(
        public readonly int $therapistUserId,
        public readonly int $fromUserId,
        public readonly string $therapistName,
        public readonly int $currentCount,
        public readonly int $maxPatients,
    ) {}

    public function getType(): NotificationType
    {
        return SystemNotificationType::PATIENT_LIMIT_REACHED;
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
            'current_count' => $this->currentCount,
            'max_patients' => $this->maxPatients,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getMetadata(): array
    {
        return [
            'current_count' => $this->currentCount,
            'max_patients' => $this->maxPatients,
        ];
    }
}
