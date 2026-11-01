<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Domains\Therapists\Support\TherapistDuplicateAccount;
use Illuminate\Database\UniqueConstraintViolationException;

trait MapsTherapistDuplicateUserFields
{
    protected function duplicateUserFieldMessage(UniqueConstraintViolationException $exception): string
    {
        return TherapistDuplicateAccount::from($exception)['message'];
    }
}
