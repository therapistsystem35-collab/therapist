<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\DTO;

/**
 * Confirm step of the import: the server-side path of the uploaded file (re-read, never the
 * client's preview), the name the admin uploaded it as, and who confirmed.
 */
final readonly class TherapistLeadImportData
{
    public function __construct(
        public string $path,
        public string $originalFileName,
        public ?int $actorId,
    ) {}
}
