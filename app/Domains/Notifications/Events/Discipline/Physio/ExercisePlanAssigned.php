<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Events\Discipline\Physio;

use App\Domains\Notifications\Contracts\NotifiableEvent;
use App\Domains\Notifications\Enums\Discipline\PhysioNotificationType;
use App\Domains\Notifications\Enums\NotificationType;

final class ExercisePlanAssigned implements NotifiableEvent
{
    public function __construct(
        public readonly int $therapistUserId,
        public readonly int $fromUserId,
        public readonly string $patientName,
    ) {}

    public function getType(): NotificationType
    {
        return PhysioNotificationType::EXERCISE_PLAN_ASSIGNED;
    }

    public function getContextUserId(): int
    {
        return $this->therapistUserId;
    }

    public function getFromUserId(): int
    {
        return $this->fromUserId;
    }

    public function getPayload(): array
    {
        return [
            'patient_name' => $this->patientName,
        ];
    }
}
