<?php

declare(strict_types=1);

namespace App\Http\Data\Shared\Patients;

use App\Domains\Injuries\Enums\CaseStatus;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Users\Enums\Gender;
use App\Domains\Users\Models\User;
use Illuminate\Support\Collection;

/** The fields of a patient header (name, age, cases, next visit), shared by the pages that show one. */
final class PatientHeader
{
    public static function name(?User $user): string
    {
        return $user?->fullName() ?? '';
    }

    public static function initials(?User $user): string
    {
        return $user?->initials() ?? '';
    }

    public static function age(?User $user): ?string
    {
        return $user?->date_of_birth !== null ? $user->date_of_birth->age.' yrs' : null;
    }

    public static function gender(?User $user): ?string
    {
        return Gender::tryFromLoose($user?->gender)?->label();
    }

    /** @param  Collection<int, Injury>  $cases */
    public static function activeCases(Collection $cases): int
    {
        return $cases->where('status', CaseStatus::Active->value)->count();
    }
}
