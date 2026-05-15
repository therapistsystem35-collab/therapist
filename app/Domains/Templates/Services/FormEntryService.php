<?php

declare(strict_types=1);

namespace App\Domains\Templates\Services;

use App\Domains\Templates\DTO\CreateFormEntryData;
use App\Domains\Templates\Interface\Repositories\IFormEntryRepository;
use App\Domains\Templates\Interface\Services\IFormEntryService;
use App\Domains\Templates\Models\FormEntry;
use Illuminate\Database\Eloquent\Collection;

class FormEntryService implements IFormEntryService
{
    public function __construct(
        private readonly IFormEntryRepository $formEntryRepository,
    ) {}

    public function listForPatient(int $patientUserId): Collection
    {
        return $this->formEntryRepository->listForPatient($patientUserId);
    }

    public function listForCase(int $injuryId): Collection
    {
        return $this->formEntryRepository->listForCase($injuryId);
    }

    public function listForSession(int $sessionId): Collection
    {
        return $this->formEntryRepository->listForSession($sessionId);
    }

    public function findWithAnswers(int $entryId): ?FormEntry
    {
        return $this->formEntryRepository->findWithAnswers($entryId);
    }

    public function createEntry(CreateFormEntryData $data): FormEntry
    {
        return $this->formEntryRepository->createWithAnswers(
            [
                'template_id' => $data->templateId,
                'therapist_id' => $data->therapistId,
                'patient_user_id' => $data->patientUserId,
                'injury_id' => $data->injuryId,
                'session_id' => $data->sessionId,
                'filled_at' => now(),
            ],
            $data->answers,
        );
    }
}
