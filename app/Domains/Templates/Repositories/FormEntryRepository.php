<?php

declare(strict_types=1);

namespace App\Domains\Templates\Repositories;

use App\Domains\Templates\Exceptions\TemplateCannotBeAssignedException;
use App\Domains\Templates\Models\FormAnswer;
use App\Domains\Templates\Models\FormEntry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class FormEntryRepository
{
    /**
     * Soft cap for case-detail form chrome (newest assignments first).
     */
    public const int CASE_LIST_MAX = 50;

    /**
     * Soft cap for template response / case-usage lists (newest first).
     */
    public const int TEMPLATE_USAGE_LIST_MAX = 50;

    /**
     * @return Collection<int, FormEntry>
     */
    public function listForCase(int $injuryId): Collection
    {
        return FormEntry::query()
            ->where('injury_id', $injuryId)
            ->whereNull('session_id')
            ->where('is_active', true)
            ->with(['template.fields', 'answers:id,form_entry_id,template_field_id,value', 'answers.templateField'])
            ->orderByDesc('assigned_at')
            ->orderByDesc('id')
            ->limit(self::CASE_LIST_MAX)
            ->get();
    }

    /**
     * @return Collection<int, FormEntry>
     */
    public function listForSession(int $sessionId): Collection
    {
        return FormEntry::query()
            ->where('session_id', $sessionId)
            ->where('is_active', true)
            ->with(['template.fields', 'answers:id,form_entry_id,template_field_id'])
            ->orderByDesc('assigned_at')
            ->orderByDesc('id')
            ->get();
    }

    public function listFilledWithAnswersForCase(int $injuryId, ?int $limit = null): Collection
    {
        $query = FormEntry::query()
            ->where('injury_id', $injuryId)
            ->whereNull('session_id')
            ->where('is_active', true)
            ->whereNotNull('filled_at')
            ->with(['answers.templateField', 'template.fields'])
            ->orderByDesc('filled_at');

        if ($limit !== null) {
            $query->limit($limit);
        }

        return $query->get();
    }

    /**
     * @param  list<int>  $sessionIds
     */
    public function listFilledWithAnswersForSessions(array $sessionIds): Collection
    {
        if ($sessionIds === []) {
            return new Collection;
        }

        return FormEntry::query()
            ->whereIn('session_id', $sessionIds)
            ->where('is_active', true)
            ->whereNotNull('filled_at')
            ->with(['answers.templateField', 'template.fields'])
            ->orderByDesc('filled_at')
            ->get();
    }

    public function findOwnedAssignment(int $entryId, int $therapistId): ?FormEntry
    {
        return FormEntry::query()
            ->with(['answers.templateField', 'template.fields', 'therapist'])
            ->whereKey($entryId)
            ->where('therapist_id', $therapistId)
            ->first();
    }

    public function findWithAnswers(int $entryId): ?FormEntry
    {
        return FormEntry::query()
            ->with(['answers.templateField', 'template.fields', 'therapist'])
            ->find($entryId);
    }

    public function createAssignment(array $entryAttributes): FormEntry
    {
        $injuryId = $entryAttributes['injury_id'] ?? null;
        $sessionId = $entryAttributes['session_id'] ?? null;

        if ($injuryId !== null && $sessionId !== null) {
            throw TemplateCannotBeAssignedException::mutuallyExclusiveScope();
        }

        if (($entryAttributes['assigned_at'] ?? null) === null) {
            throw TemplateCannotBeAssignedException::assignedAtRequired();
        }

        return FormEntry::query()->create($entryAttributes);
    }

    public function upsertAnswer(int $formEntryId, int $templateFieldId, string $value): FormAnswer
    {
        return FormAnswer::query()->updateOrCreate(
            [
                'form_entry_id' => $formEntryId,
                'template_field_id' => $templateFieldId,
            ],
            [
                'value' => $value,
            ],
        );
    }

    public function hasActiveAssignment(int $templateId, ?int $injuryId, ?int $sessionId): bool
    {
        return FormEntry::query()
            ->where('template_id', $templateId)
            ->where('is_active', true)
            ->when(
                $injuryId !== null,
                static fn (Builder $query): Builder => $query->where('injury_id', $injuryId)->whereNull('session_id'),
            )
            ->when(
                $sessionId !== null,
                static fn (Builder $query): Builder => $query->where('session_id', $sessionId),
            )
            ->exists();
    }

    public function deleteAnswer(int $formEntryId, int $templateFieldId): void
    {
        FormAnswer::query()
            ->where('form_entry_id', $formEntryId)
            ->where('template_field_id', $templateFieldId)
            ->delete();
    }

    public function clearFilledAt(int $formEntryId): void
    {
        FormEntry::query()
            ->whereKey($formEntryId)
            ->update(['filled_at' => null]);
    }

    public function deleteEntry(FormEntry $entry): void
    {
        $entry->delete();
    }

    public function touchFilledAt(int $formEntryId): void
    {
        FormEntry::query()
            ->whereKey($formEntryId)
            ->whereNull('filled_at')
            ->update(['filled_at' => now()]);
    }

    public function listCaseUsagesForTemplate(
        int $templateId,
        int $therapistId,
        int $limit = self::TEMPLATE_USAGE_LIST_MAX,
    ): Collection {
        return $this->caseUsagesForTemplateQuery($templateId, $therapistId)
            ->with([
                'injury:id,title',
                // patient() is User via patient_user_id — name columns only.
                'patient:id,first_name,middle_name,last_name',
            ])
            ->orderByDesc('assigned_at')
            ->orderByDesc('id')
            ->limit(max(1, $limit))
            ->get();
    }

    public function countCaseUsagesForTemplate(int $templateId, int $therapistId): int
    {
        return $this->caseUsagesForTemplateQuery($templateId, $therapistId)->count();
    }

    public function findCaseUsageForTemplate(int $entryId, int $templateId, int $therapistId): ?FormEntry
    {
        return $this->caseUsagesForTemplateQuery($templateId, $therapistId)
            ->find($entryId);
    }

    public function setActive(FormEntry $entry, bool $active): FormEntry
    {
        $entry->update(['is_active' => $active]);

        return $entry->fresh();
    }

    public function countForPatientUser(int $patientUserId): int
    {
        if ($patientUserId <= 0) {
            return 0;
        }

        return FormEntry::query()
            ->where('patient_user_id', $patientUserId)
            ->count();
    }

    private function caseUsagesForTemplateQuery(int $templateId, int $therapistId): Builder
    {
        return FormEntry::query()
            ->where('template_id', $templateId)
            ->where('therapist_id', $therapistId)
            ->whereNotNull('injury_id')
            ->whereNull('session_id');
    }
}
