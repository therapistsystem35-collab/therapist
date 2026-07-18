<?php

declare(strict_types=1);

namespace App\Domains\Storage\DTO;

/**
 * Bytes atomically reserved against therapist_profiles.storage_used_bytes.
 * Must be released via UploadGuard::release() if the upload does not complete.
 */
final readonly class StorageQuotaReservation
{
    public function __construct(
        public int $therapistProfileId,
        public int $reservedBytes,
    ) {}
}
