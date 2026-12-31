<?php

declare(strict_types=1);

namespace App\Domains\Patients\Enums;

use App\Domains\Users\Models\User;

enum PatientReportsAccessStatus: string
{
    case NotApplicable = 'not_applicable';
    case Pending = 'pending';
    case Approved = 'approved';
    case Declined = 'declined';

    /**
     * The status a newly created patient file starts with: approved for the person's first file,
     * pending when they already claimed their portal account, otherwise not applicable.
     */
    public static function initialFor(bool $isFirstRelationship, User $patientUser): self
    {
        if ($isFirstRelationship) {
            return self::Approved;
        }

        if ($patientUser->hasClaimedAccount()) {
            return self::Pending;
        }

        return self::NotApplicable;
    }
}
