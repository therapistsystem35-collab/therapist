<?php

declare(strict_types=1);

namespace App\Domains\Templates\Repositories;

use App\Domains\Templates\Models\FormAnswer;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\TemplateField;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

class TemplateResponseRepository
{
    private const string ORDER_TS = 'COALESCE(form_entries.filled_at, form_entries.assigned_at, form_entries.created_at)';

    /**
     * @return Collection<int, TemplateField>
     */
    public function fieldsForTemplate(int $templateId): Collection
    {
        return TemplateField::query()
            ->where('template_id', $templateId)
            ->orderBy('order_indx')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return array{total: int, filled: int}
     */
    public function counts(int $templateId, int $therapistId): array
    {
        $base = $this->activeEntries($templateId, $therapistId);

        return [
            'total' => (clone $base)->count(),
            'filled' => (clone $base)->whereNotNull('filled_at')->count(),
        ];
    }

    /**
     * Entry rows for the submissions list. Answers are not loaded.
     *
     * @return LengthAwarePaginator<int, FormEntry>
     */
    public function paginateSubmissions(
        int $templateId,
        int $therapistId,
        string $search,
        int $page,
        int $perPage,
    ): LengthAwarePaginator {
        return $this->orderedSubmissions($templateId, $therapistId, $search)
            ->with([
                'patient:id,first_name,middle_name,last_name',
                'injury:id,title',
                'session:id,session_date',
            ])
            ->paginate($perPage, ['form_entries.*'], 'page', max(1, $page));
    }

    /** Soft cap for the Responses "whom" picker (newest first). */
    public const int SUBMISSION_PICKER_MAX = 50;

    /**
     * Lightweight newest-first rows for the Responses "whom" picker. Answers are not loaded.
     *
     * @return Collection<int, FormEntry>
     */
    public function listSubmissionsForPicker(
        int $templateId,
        int $therapistId,
        int $limit = self::SUBMISSION_PICKER_MAX,
    ): Collection {
        return $this->orderedSubmissions($templateId, $therapistId, '')
            ->with([
                'patient:id,first_name,middle_name,last_name',
                'injury:id,title',
                'session:id,session_date',
            ])
            ->limit(max(1, $limit))
            ->get(['form_entries.*']);
    }

    public function firstSubmissionId(int $templateId, int $therapistId): ?int
    {
        $id = $this->orderedSubmissions($templateId, $therapistId, '')
            ->value('form_entries.id');

        return $id !== null ? (int) $id : null;
    }

    public function findSubmission(int $entryId, int $templateId, int $therapistId): ?FormEntry
    {
        return $this->activeEntries($templateId, $therapistId)
            ->with(['answers', 'template.fields', 'patient', 'injury', 'session'])
            ->whereKey($entryId)
            ->first();
    }

    /**
     * Position of one entry in the newest-first filtered list, plus its neighbors.
     *
     * @return array{index: int, total: int, previous_id: int|null, next_id: int|null}|null
     */
    public function submissionCursor(
        int $entryId,
        int $templateId,
        int $therapistId,
        string $search,
    ): ?array {
        $matches = $this->submissionsQuery($templateId, $therapistId, $search)
            ->whereKey($entryId)
            ->first(['form_entries.id', 'form_entries.filled_at', 'form_entries.assigned_at', 'form_entries.created_at']);

        if ($matches === null) {
            return null;
        }

        $ts = ($matches->filled_at ?? $matches->assigned_at ?? $matches->created_at)?->toDateTimeString();
        $total = $this->submissionsQuery($templateId, $therapistId, $search)->count();
        $newer = $this->newerThan($templateId, $therapistId, $search, $ts, (int) $matches->id)->count();

        $previousId = $this->newerThan($templateId, $therapistId, $search, $ts, (int) $matches->id)
            ->orderByRaw(self::ORDER_TS.' asc')
            ->orderBy('form_entries.id')
            ->value('form_entries.id');

        $nextId = $this->olderThan($templateId, $therapistId, $search, $ts, (int) $matches->id)
            ->orderByRaw(self::ORDER_TS.' desc')
            ->orderByDesc('form_entries.id')
            ->value('form_entries.id');

        return [
            'index' => $newer + 1,
            'total' => $total,
            'previous_id' => $previousId !== null ? (int) $previousId : null,
            'next_id' => $nextId !== null ? (int) $nextId : null,
        ];
    }

    /**
     * @return array<int, int>
     */
    public function answerCountsByField(int $templateId, int $therapistId): array
    {
        $counts = FormAnswer::query()
            ->selectRaw('template_field_id, COUNT(*) as aggregate')
            ->whereIn('form_entry_id', $this->activeEntryIds($templateId, $therapistId))
            ->groupBy('template_field_id')
            ->pluck('aggregate', 'template_field_id');

        $mapped = [];

        foreach ($counts as $fieldId => $aggregate) {
            $mapped[(int) $fieldId] = (int) $aggregate;
        }

        return $mapped;
    }

    /**
     * Decrypt only the answer rows for these fields. Entries are not hydrated.
     *
     * @param  list<int>  $fieldIds
     */
    public function eachAnswerForFields(
        int $templateId,
        int $therapistId,
        array $fieldIds,
        callable $callback,
    ): void {
        if ($fieldIds === []) {
            return;
        }

        FormAnswer::query()
            ->select(['id', 'template_field_id', 'value'])
            ->whereIn('template_field_id', $fieldIds)
            ->whereIn('form_entry_id', $this->activeEntryIds($templateId, $therapistId))
            ->chunkById(400, function (Collection $answers) use ($callback): void {
                foreach ($answers as $answer) {
                    $callback($answer);
                }
            });
    }

    /**
     * One question's answers, newest first, with the patient on that page only.
     *
     * @return LengthAwarePaginator<int, FormAnswer>
     */
    public function paginateAnswersForField(
        int $templateId,
        int $therapistId,
        int $fieldId,
        int $page,
        int $perPage,
    ): LengthAwarePaginator {
        return FormAnswer::query()
            ->where('template_field_id', $fieldId)
            ->whereIn('form_entry_id', $this->activeEntryIds($templateId, $therapistId))
            ->with(['formEntry.patient:id,first_name,middle_name,last_name'])
            ->orderByDesc('id')
            ->paginate($perPage, ['*'], 'page', max(1, $page));
    }

    /**
     * @return Builder<FormEntry>
     */
    private function activeEntries(int $templateId, int $therapistId): Builder
    {
        return FormEntry::query()
            ->where('form_entries.template_id', $templateId)
            ->where('form_entries.therapist_id', $therapistId)
            ->where('form_entries.is_active', true);
    }

    /**
     * @return Builder<FormEntry>
     */
    private function activeEntryIds(int $templateId, int $therapistId): Builder
    {
        return $this->activeEntries($templateId, $therapistId)->select('form_entries.id');
    }

    /**
     * @return Builder<FormEntry>
     */
    private function submissionsQuery(int $templateId, int $therapistId, string $search): Builder
    {
        $query = $this->activeEntries($templateId, $therapistId);
        $search = trim($search);

        if ($search !== '') {
            $like = '%'.addcslashes($search, '\\%_').'%';
            $query->whereHas('patient', function (Builder $patient) use ($like): void {
                $patient->where('first_name', 'ilike', $like)
                    ->orWhere('middle_name', 'ilike', $like)
                    ->orWhere('last_name', 'ilike', $like)
                    ->orWhereRaw(
                        "concat_ws(' ', first_name, middle_name, last_name) ilike ?",
                        [$like],
                    );
            });
        }

        return $query;
    }

    /**
     * @return Builder<FormEntry>
     */
    private function orderedSubmissions(int $templateId, int $therapistId, string $search): Builder
    {
        return $this->submissionsQuery($templateId, $therapistId, $search)
            ->orderByRaw(self::ORDER_TS.' desc')
            ->orderByDesc('form_entries.id');
    }

    /**
     * @return Builder<FormEntry>
     */
    private function newerThan(
        int $templateId,
        int $therapistId,
        string $search,
        ?string $ts,
        int $entryId,
    ): Builder {
        return $this->submissionsQuery($templateId, $therapistId, $search)
            ->where(function (Builder $query) use ($ts, $entryId): void {
                $query->whereRaw(self::ORDER_TS.' > ?', [$ts])
                    ->orWhere(function (Builder $tied) use ($ts, $entryId): void {
                        $tied->whereRaw(self::ORDER_TS.' = ?', [$ts])
                            ->where('form_entries.id', '>', $entryId);
                    });
            });
    }

    /**
     * @return Builder<FormEntry>
     */
    private function olderThan(
        int $templateId,
        int $therapistId,
        string $search,
        ?string $ts,
        int $entryId,
    ): Builder {
        return $this->submissionsQuery($templateId, $therapistId, $search)
            ->where(function (Builder $query) use ($ts, $entryId): void {
                $query->whereRaw(self::ORDER_TS.' < ?', [$ts])
                    ->orWhere(function (Builder $tied) use ($ts, $entryId): void {
                        $tied->whereRaw(self::ORDER_TS.' = ?', [$ts])
                            ->where('form_entries.id', '<', $entryId);
                    });
            });
    }
}
