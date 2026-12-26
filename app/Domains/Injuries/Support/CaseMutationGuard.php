<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Support;

use App\Domains\Injuries\Enums\CaseStatus;
use App\Domains\Injuries\Exceptions\InvalidCaseStateException;
use App\Domains\Injuries\Models\Injury;

final class CaseMutationGuard
{
    public static function isClosed(Injury $case): bool
    {
        return $case->status === CaseStatus::Closed->value;
    }

    public static function assertOpen(Injury $case, string $message): void
    {
        if (self::isClosed($case)) {
            throw new InvalidCaseStateException($message);
        }
    }
}
