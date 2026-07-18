<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Support;

use App\Domains\Patients\Support\PatientDocumentStorage;
use DateTimeInterface;

final class ExerciseImageStorage
{
    public static function temporaryUrl(string $objectKey, ?DateTimeInterface $expiresAt = null): string
    {
        $path = PatientDocumentStorage::normalizePath($objectKey);

        return PatientDocumentStorage::disk()->temporaryUrl(
            $path,
            $expiresAt ?? now()->addMinutes(5),
        );
    }
}
