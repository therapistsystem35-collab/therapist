<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Interface\Repositories;

use App\Domains\Injuries\DTO\CreateCaseData;
use App\Domains\Injuries\Models\Injury;
use Illuminate\Database\Eloquent\Collection;

interface IInjuryRepository
{
    public function createForPatient(CreateCaseData $data): Injury;

    public function listForPatient(int $patientUserId, int $therapistUserId): Collection;

    public function findForPatient(int $injuryId, int $patientUserId): ?Injury;

    public function caseBelongsToPatient(int $injuryId, int $patientUserId): bool;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function updateCase(Injury $injury, array $attributes): Injury;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function updateReferralBackground(Injury $injury, array $attributes): Injury;

    public function closeCase(Injury $injury): Injury;
}
