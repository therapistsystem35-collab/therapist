<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Enums\Clinical;

use App\Domains\Notifications\Enums\NotificationType;

enum ClinicalNotificationType: string implements NotificationType
{
    case PATIENT_CREATED          = 'patient_created';
    case PATIENT_PORTAL_ACTIVATED = 'patient_portal_activated';
    case REPORTS_ACCESS_REQUESTED = 'reports_access_requested';
    case CASE_OPENED              = 'case_opened';
    case CASE_CLOSED              = 'case_closed';
    case PATIENT_INACTIVITY       = 'patient_inactivity';

    public function value(): string
    {
        return $this->value;
    }

    public function label(): string
    {
        return match ($this) {
            self::PATIENT_CREATED          => 'New Patient',
            self::PATIENT_PORTAL_ACTIVATED => 'Patient Activated Portal',
            self::REPORTS_ACCESS_REQUESTED => 'Reports Access Requested',
            self::CASE_OPENED              => 'Case Opened',
            self::CASE_CLOSED              => 'Case Closed',
            self::PATIENT_INACTIVITY       => 'Patient Inactive',
        };
    }

    public function isSystemAlert(): bool
    {
        return false;
    }
}
