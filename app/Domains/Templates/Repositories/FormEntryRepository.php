<?php

declare(strict_types=1);

namespace App\Domains\Templates\Repositories;

use App\Domains\Templates\Interface\Repositories\IFormEntryRepository;
use App\Domains\Templates\Models\FormAnswer;
use App\Domains\Templates\Models\FormEntry;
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
            ->with('template')
            ->orderByDesc('filled_at')
            ->get();
    }

    public function listForCase(int $injuryId): Collection
    {
        return FormEntry::query()
            ->where('injury_id', $injuryId)
            ->whereNull('session_id')
            ->with('template')
            ->orderByDesc('filled_at')
            ->get();
    }

    public function listForSession(int $sessionId): Collection
    {
        return FormEntry::query()
            ->where('session_id', $sessionId)
            ->with('template')
            ->orderByDesc('filled_at')
            ->get();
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
}
