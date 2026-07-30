<?php

declare(strict_types=1);

namespace App\Domains\Templates\Repositories;

use App\Domains\Templates\Interface\Repositories\IFormEntryRepository;
use App\Domains\Templates\Models\FormAnswer;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Exceptions\TemplateCannotBeAssignedException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class FormEntryRepository implements IFormEntryRepository
{
    public function listForPatient(int $patientUserId): Collection
    {
        return FormEntry::query()
            ->where('patient_user_id', $patientUserId)
            ->whereNull('injury_id')
            ->whereNull('session_id')
            ->where('is_active', true)
            ->with('template')
            ->orderByDesc('filled_at')
            ->get();
    }

    public function listForCase(int $injuryId): Collection
    {
        return FormEntry::query()
            ->where('injury_id', $injuryId)
            ->whereNull('session_id')
            ->where('is_active', true)
            ->with('template')
            ->orderByDesc('assigned_at')
            ->get();
    }

    public function listForSession(int $sessionId): Collection
    {
        return FormEntry::query()
            ->where('session_id', $sessionId)
            ->where('is_active', true)
            ->with('template')
            ->orderByDesc('assigned_at')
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

    public function createWithAnswers(array $entryAttributes, array $answers): FormEntry
    {
        return DB::transaction(function () use ($entryAttributes, $answers): FormEntry {
            $entry = FormEntry::query()->create($entryAttributes);

            foreach ($answers as $fieldId => $value) {
                FormAnswer::query()->create([
                    'form_entry_id' => $entry->id,
                    'template_field_id' => $fieldId,
                    'value' => $value ?? '',
                ]);
            }

            return $entry->fresh(['answers.templateField', 'template']);
        });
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

    public function touchFilledAt(int $formEntryId): void
    {
        FormEntry::query()
            ->whereKey($formEntryId)
            ->whereNull('filled_at')
            ->update(['filled_at' => now()]);
    }

    public function listCaseUsagesForTemplate(int $templateId, int $therapistId): Collection
    {
        return $this->caseUsagesForTemplateQuery($templateId, $therapistId)
            ->with(['injury', 'patient'])
            ->orderByDesc('assigned_at')
            ->get();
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

    private function caseUsagesForTemplateQuery(int $templateId, int $therapistId): Builder
    {
        return FormEntry::query()
            ->where('template_id', $templateId)
            ->where('therapist_id', $therapistId)
            ->whereNotNull('injury_id')
            ->whereNull('session_id');
    }
}
