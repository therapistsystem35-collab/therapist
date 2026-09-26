<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Support;

use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadStatus;

/**
 * Maps lead statuses to scoped CSS badge modifier suffixes for the admin list.
 */
final class TherapistLeadStatusBadgeVariant
{
    public static function for(TherapistLeadStatus $status): string
    {
        return match ($status) {
            TherapistLeadStatus::NotContacted => 'muted',
            TherapistLeadStatus::Contacted => 'info',
            TherapistLeadStatus::Interested => 'success',
            TherapistLeadStatus::FollowUpLater => 'warning',
            TherapistLeadStatus::NotInterested => 'danger',
            TherapistLeadStatus::Subscribed => 'primary',
        };
    }
}
