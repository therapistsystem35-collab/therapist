<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Enums;

enum BroadcastAudience: string
{
    case AllUsers = 'all_users';
    case AllTherapists = 'all_therapists';
    case TherapistsByPlan = 'therapists_by_plan';
    case AllPatients = 'all_patients';
    case SpecificUser = 'specific_user';

    public function isBulk(): bool
    {
        return $this !== self::SpecificUser;
    }
}
