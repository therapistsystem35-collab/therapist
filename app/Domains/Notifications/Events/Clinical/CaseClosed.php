<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Events\Clinical;

use App\Domains\Notifications\Contracts\NotifiableEvent;
use App\Domains\Notifications\Enums\Clinical\ClinicalNotificationType;
use App\Domains\Notifications\Enums\NotificationType;

final class CaseClosed implements NotifiableEvent
{
    public function __construct(
        public readonly int $therapistUserId,
        public readonly int $fromUserId,
        public readonly string $patientName,
        public readonly string $caseTitle,
    ) {}

    public function getType(): NotificationType
    {
        return ClinicalNotificationType::CASE_CLOSED;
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
            'case_title'   => $this->caseTitle,
        ];
    }
}
