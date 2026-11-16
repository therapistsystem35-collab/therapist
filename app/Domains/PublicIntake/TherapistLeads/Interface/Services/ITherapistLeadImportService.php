<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Interface\Services;

use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadImportPreviewData;
use App\Domains\PublicIntake\TherapistLeads\Exceptions\TherapistLeadImportException;

interface ITherapistLeadImportService
{
    /**
     * Reads the file at $path and sorts every row into new, duplicate, already a therapist, or
     * invalid. Writes nothing. $originalFileName is the name the admin uploaded (it sets the batch).
     *
     * @throws TherapistLeadImportException
     */
    public function preview(string $path, string $originalFileName): TherapistLeadImportPreviewData;
}
