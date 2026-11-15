<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Interface\Support;

use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadImportRawRowData;
use App\Domains\PublicIntake\TherapistLeads\Exceptions\TherapistLeadImportException;

interface ITherapistLeadImportReader
{
    /**
     * Reads the configured lead sheet of the workbook at $path. Fully empty rows are left out.
     *
     * @return list<TherapistLeadImportRawRowData>
     *
     * @throws TherapistLeadImportException when the file, the sheet or its headers are unusable,
     *                                      or it has more rows than therapist_leads.import.max_rows
     */
    public function read(string $path): array;
}
