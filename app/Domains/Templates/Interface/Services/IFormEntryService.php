<?php

declare(strict_types=1);

namespace App\Domains\Templates\Interface\Services;

use App\Domains\Templates\DTO\AssignTemplateToCaseData;
use App\Domains\Templates\DTO\AssignTemplateToSessionData;
use App\Domains\Templates\DTO\CreateFormEntryData;
use App\Domains\Templates\DTO\SaveFormEntryAnswerData;
use App\Domains\Templates\Models\FormAnswer;
use App\Domains\Templates\Models\FormEntry;
use Illuminate\Database\Eloquent\Collection;

interface IFormEntryService
{
    /**
     * @return Collection<int, FormEntry>
     */
    public function listForPatient(int $patientUserId): Collection;

    /**
     * @return Collection<int, FormEntry>
     */
    public function listForCase(int $injuryId): Collection;

    /**
     * @return Collection<int, FormEntry>
     */
    public function listForSession(int $sessionId): Collection;

    public function findOwnedAssignment(int $entryId, int $therapistId): ?FormEntry;

    public function findWithAnswers(int $entryId): ?FormEntry;

    public function createEntry(CreateFormEntryData $data): FormEntry;

    public function assignToCase(AssignTemplateToCaseData $data): FormEntry;

    public function assignToSession(AssignTemplateToSessionData $data): FormEntry;

    public function saveAnswer(SaveFormEntryAnswerData $data): FormAnswer;

    /**
     * @return Collection<int, FormEntry>
     */
    public function listCaseUsagesForTemplate(int $templateId, int $therapistId): Collection;

    public function setAssignmentActive(int $entryId, int $therapistId, bool $active): FormEntry;

    public function setCaseUsageActive(int $entryId, int $templateId, int $therapistId, bool $active): FormEntry;
}
