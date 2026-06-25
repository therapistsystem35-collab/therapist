<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Enums\Discipline;

use App\Domains\Notifications\Enums\NotificationType;

enum PhysioNotificationType: string implements NotificationType
{
    case SESSION_COMPLETED       = 'physio_session_completed';
    case EXERCISE_PLAN_ASSIGNED  = 'physio_exercise_plan_assigned';
    case ASSESSMENT_DUE          = 'physio_assessment_due';

    public function value(): string
    {
        return $this->value;
    }

    public function label(): string
    {
        return match ($this) {
            self::SESSION_COMPLETED      => 'Session Completed',
            self::EXERCISE_PLAN_ASSIGNED => 'Exercise Plan Assigned',
            self::ASSESSMENT_DUE         => 'Assessment Due',
        };
    }

    public function isSystemAlert(): bool
    {
        return false;
    }
}
