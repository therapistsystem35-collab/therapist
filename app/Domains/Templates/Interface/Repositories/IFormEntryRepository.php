<?php

declare(strict_types=1);

namespace App\Domains\Templates\Interface\Repositories;

use App\Domains\Templates\Models\FormAnswer;
use App\Domains\Templates\Models\FormEntry;
use Illuminate\Database\Eloquent\Collection;

interface IFormEntryRepository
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

    /**
     * @param  array<string, mixed>  $entryAttributes
     * @param  array<int, string>  $answers  template_field_id => value
     */
    public function createWithAnswers(array $entryAttributes, array $answers): FormEntry;

    /**
     * @param  array<string, mixed>  $entryAttributes
     */
    public function createAssignment(array $entryAttributes): FormEntry;

    public function upsertAnswer(int $formEntryId, int $templateFieldId, string $value): FormAnswer;

    public function touchFilledAt(int $formEntryId): void;

    /**
     * @return Collection<int, FormEntry>
     */
    public function listCaseUsagesForTemplate(int $templateId, int $therapistId): Collection;

    public function findCaseUsageForTemplate(int $entryId, int $templateId, int $therapistId): ?FormEntry;

    public function setActive(FormEntry $entry, bool $active): FormEntry;
}
