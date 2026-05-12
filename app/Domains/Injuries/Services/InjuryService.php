<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Services;

use App\Domains\Injuries\DTO\CreateCaseData;
use App\Domains\Injuries\DTO\UpdateCaseData;
use App\Domains\Injuries\Interface\Repositories\IInjuryRepository;
use App\Domains\Injuries\Interface\Services\IInjuryService;
use App\Domains\Injuries\Models\Injury;
use Illuminate\Database\Eloquent\Collection;

class InjuryService implements IInjuryService
{
    public function __construct(
        private readonly IInjuryRepository $injuryRepository,
    ) {}

    public function createForPatient(CreateCaseData $data): Injury
    {
        $therapistUserId = (int) auth()->id();

        $caseData = new CreateCaseData(
            patientUserId: $data->patientUserId,
            therapistUserId: $therapistUserId,
            title: $data->title,
            diagnose: $data->diagnose,
            injuryType: $data->injuryType,
            bodyArea: $data->bodyArea,
            severity: $data->severity,
            cause: $data->cause,
            injuryDate: $data->injuryDate,
            notes: $data->notes,
            status: $data->status,
        );

        return $this->injuryRepository->createForPatient($caseData);
    }

    public function listForPatient(int $patientUserId, int $therapistUserId): Collection
    {
        return $this->injuryRepository->listForPatient($patientUserId, $therapistUserId);
    }

    public function findForPatient(int $injuryId, int $patientUserId): ?Injury
    {
        $caseBelongsToTherapist = $this->injuryRepository
            ->listForPatient($patientUserId, (int) auth()->id())
            ->contains(fn (Injury $injury): bool => (int) $injury->id === $injuryId);

        if (! $caseBelongsToTherapist) {
            return null;
        }

        return $this->injuryRepository->findForPatient($injuryId, $patientUserId);
    }

    public function updateCase(Injury $injury, UpdateCaseData $data): Injury
    {
        return $this->injuryRepository->updateCase($injury, [
            'title' => $data->title,
            'diagnose' => $data->diagnose,
            'injury_type' => $data->injuryType,
            'body_area' => $data->bodyArea,
            'severity' => $data->severity,
            'cause' => $data->cause,
            'injury_date' => $data->injuryDate,
            'notes' => $data->notes,
            'status' => $data->status,
            'end_date' => $data->endDate,
        ]);
    }

    public function closeCase(Injury $injury): Injury
    {
        return $this->injuryRepository->closeCase($injury);
    }
}
