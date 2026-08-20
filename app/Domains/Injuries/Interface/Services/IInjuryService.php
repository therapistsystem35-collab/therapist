<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Interface\Services;

use App\Domains\Injuries\DTO\CreateCaseData;
use App\Domains\Injuries\DTO\UpdateCaseData;
use App\Domains\Injuries\DTO\UpdateCaseReferralBackgroundData;
use App\Domains\Injuries\Models\Injury;
use Illuminate\Database\Eloquent\Collection;

interface IInjuryService
{
    public function createForPatient(CreateCaseData $data): Injury;

    public function listForPatient(int $patientUserId, int $therapistUserId): Collection;

    public function findForPatient(int $injuryId, int $patientUserId): ?Injury;

    public function updateCase(Injury $injury, UpdateCaseData $data): Injury;

    public function updateReferralBackground(Injury $injury, UpdateCaseReferralBackgroundData $data): Injury;

    public function closeCase(Injury $injury): Injury;
}
