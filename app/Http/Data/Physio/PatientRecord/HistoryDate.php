<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\PatientRecord;

use App\Core\Support\DisplayDate;
use Carbon\CarbonInterface;

/** The two forms of a history date: Y-m-d for the edit form, padded for reading. */
final class HistoryDate
{
    public static function value(mixed $value): ?string
    {
        return $value instanceof CarbonInterface ? $value->format('Y-m-d') : null;
    }

    public static function label(mixed $value): ?string
    {
        return $value instanceof CarbonInterface ? $value->format(DisplayDate::PADDED) : null;
    }
}
