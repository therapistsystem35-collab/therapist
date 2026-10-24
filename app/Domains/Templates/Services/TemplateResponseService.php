<?php

declare(strict_types=1);

namespace App\Domains\Templates\Services;

use App\Domains\Templates\DTO\TemplateQuestionSummaryData;
use App\Domains\Templates\DTO\TemplateResponseOverviewData;
use App\Domains\Templates\DTO\TemplateSubmissionCursorData;
use App\Domains\Templates\Enums\TemplateFieldType;
use App\Domains\Templates\Models\FormAnswer;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\TemplateField;
use App\Domains\Templates\Repositories\TemplateResponseRepository;
use App\Domains\Templates\Support\TemplateAnswerValidator;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Read model for the template Responses tab.
 *
 * Answer values are encrypted, so distributions are counted in PHP from the
 * rows of one question. The submissions list never loads those rows.
 */
class TemplateResponseService
{
    public const int SUBMISSION_PAGE_SIZE = 15;

    public const int TEXT_PAGE_SIZE = 8;

    public const int TEXT_PREVIEW_SIZE = 5;

    public function __construct(
        private readonly TemplateResponseRepository $responses,
        private readonly FormEntryService $formEntryService,
    ) {}

    /**
     * @return array{total: int, filled: int}
     */
    public function counts(int $templateId, int $therapistId): array
    {
        return $this->responses->counts($templateId, $therapistId);
    }

    /**
     * @return LengthAwarePaginator<int, FormEntry>
     */
    public function submissions(
        int $templateId,
        int $therapistId,
        string $search,
        int $page,
    ): LengthAwarePaginator {
        return $this->responses->paginateSubmissions(
            $templateId,
            $therapistId,
            $search,
            $page,
            self::SUBMISSION_PAGE_SIZE,
        );
    }

    public function findSubmission(int $entryId, int $templateId, int $therapistId): ?FormEntry
    {
        return $this->responses->findSubmission($entryId, $templateId, $therapistId);
    }

    public function firstSubmissionId(int $templateId, int $therapistId): ?int
    {
        return $this->responses->firstSubmissionId($templateId, $therapistId);
    }

    /**
     * @return Collection<int, FormEntry>
     */
    public function submissionsForPicker(int $templateId, int $therapistId): Collection
    {
        return $this->responses->listSubmissionsForPicker($templateId, $therapistId);
    }

    public function submissionCursor(
        int $entryId,
        int $templateId,
        int $therapistId,
        string $search = '',
    ): ?TemplateSubmissionCursorData {
        $cursor = $this->responses->submissionCursor($entryId, $templateId, $therapistId, $search);

        if ($cursor === null) {
            return null;
        }

        return new TemplateSubmissionCursorData(
            index: $cursor['index'],
            total: $cursor['total'],
            previousId: $cursor['previous_id'],
            nextId: $cursor['next_id'],
        );
    }

    /**
     * Answered questions in template order, plus active info blocks.
     * Unanswered questions and deactivated questions this entry never answered are omitted.
     *
     * @return list<array{kind: string, label: string, value: string, deactivated: bool, fieldId: int|null}>
     */
    public function submissionLines(FormEntry $entry, ?int $fieldId = null): array
    {
        $fields = $entry->template?->fields;

        if ($fields === null) {
            return [];
        }

        $answers = [];

        foreach ($entry->answers as $answer) {
            $answers[(int) $answer->template_field_id] = $answer;
        }

        $lines = [];

        foreach ($fields->sortBy([['order_indx', 'asc'], ['id', 'asc']]) as $field) {
            $type = TemplateFieldType::tryFrom((string) $field->type);

            if ($type === null) {
                continue;
            }

            if ($fieldId !== null && (int) $field->id !== $fieldId) {
                continue;
            }

            if ($type === TemplateFieldType::Section) {
                if ($fieldId !== null) {
                    continue;
                }

                if ($field->archived_at === null) {
                    $lines[] = [
                        'kind' => 'section',
                        'label' => (string) $field->label,
                        'value' => '',
                        'deactivated' => false,
                        'fieldId' => (int) $field->id,
                    ];
                }

                continue;
            }

            $answer = $answers[(int) $field->id] ?? null;

            if (! $answer instanceof FormAnswer || ! $this->answerIsPresent($field, (string) $answer->value)) {
                continue;
            }

            $lines[] = [
                'kind' => 'answer',
                'label' => (string) $field->label,
                'value' => $this->formEntryService->displayValue($field, (string) $answer->value),
                'deactivated' => $field->archived_at !== null,
                'fieldId' => (int) $field->id,
            ];
        }

        return $lines;
    }

    public function overview(int $templateId, int $therapistId): TemplateResponseOverviewData
    {
        $counts = $this->responses->counts($templateId, $therapistId);
        $included = $this->includedFields($templateId, $therapistId);
        $distributionIds = [];

        foreach ($included as $field) {
            if ($this->kind($field) === 'distribution') {
                $distributionIds[] = (int) $field->id;
            }
        }

        $tallies = $this->emptyTallies($included);
        $this->responses->eachAnswerForFields(
            $templateId,
            $therapistId,
            $distributionIds,
            function (FormAnswer $answer) use ($included, &$tallies): void {
                $field = $included->firstWhere('id', (int) $answer->template_field_id);

                if (! $field instanceof TemplateField) {
                    return;
                }

                $this->tally($field, (string) $answer->value, $tallies[(int) $field->id]);
            },
        );

        $questions = [];
        $number = 1;

        foreach ($included as $field) {
            $fieldId = (int) $field->id;
            $tally = $tallies[$fieldId];

            if ($this->kind($field) === 'text') {
                $page = $this->responses->paginateAnswersForField(
                    $templateId,
                    $therapistId,
                    $fieldId,
                    1,
                    self::TEXT_PREVIEW_SIZE,
                );
                $questions[] = $this->textSummary($field, $number, $page, self::TEXT_PREVIEW_SIZE);
            } else {
                $questions[] = $this->distributionSummary($field, $number, $tally);
            }

            $number++;
        }

        return new TemplateResponseOverviewData(
            total: $counts['total'],
            filled: $counts['filled'],
            questions: $questions,
        );
    }

    /**
     * @return list<array{id: int, label: string}>
     */
    public function questionChoices(int $templateId, int $therapistId): array
    {
        $choices = [];

        foreach ($this->includedFields($templateId, $therapistId) as $field) {
            $choices[] = [
                'id' => (int) $field->id,
                'label' => (string) ($field->label !== '' ? $field->label : 'Untitled question'),
            ];
        }

        return $choices;
    }

    public function question(
        int $templateId,
        int $therapistId,
        ?int $fieldId,
        int $page,
    ): ?TemplateQuestionSummaryData {
        $included = $this->includedFields($templateId, $therapistId);

        if ($included->isEmpty()) {
            return null;
        }

        $field = $fieldId !== null
            ? $included->firstWhere('id', $fieldId)
            : $included->first();

        if (! $field instanceof TemplateField) {
            return null;
        }

        $number = $included->values()->search(
            static fn (TemplateField $candidate): bool => (int) $candidate->id === (int) $field->id,
        );

        $position = is_int($number) ? $number + 1 : 1;

        if ($this->kind($field) === 'text') {
            $answers = $this->responses->paginateAnswersForField(
                $templateId,
                $therapistId,
                (int) $field->id,
                $page,
                self::TEXT_PAGE_SIZE,
            );

            return $this->textSummary($field, $position, $answers, self::TEXT_PAGE_SIZE);
        }

        $tallies = $this->emptyTallies(new Collection([$field]));
        $this->responses->eachAnswerForFields(
            $templateId,
            $therapistId,
            [(int) $field->id],
            function (FormAnswer $answer) use ($field, &$tallies): void {
                $this->tally($field, (string) $answer->value, $tallies[(int) $field->id]);
            },
        );

        return $this->distributionSummary($field, $position, $tallies[(int) $field->id]);
    }

    /**
     * @return Collection<int, TemplateField>
     */
    private function includedFields(int $templateId, int $therapistId): Collection
    {
        $counts = $this->responses->answerCountsByField($templateId, $therapistId);

        return $this->responses->fieldsForTemplate($templateId)
            ->filter(function (TemplateField $field) use ($counts): bool {
                $type = TemplateFieldType::tryFrom((string) $field->type);

                if ($type === null || ! $type->isAnswerable()) {
                    return false;
                }

                if ($field->archived_at === null) {
                    return true;
                }

                return ($counts[(int) $field->id] ?? 0) > 0;
            })
            ->values();
    }

    private function kind(TemplateField $field): string
    {
        $type = TemplateFieldType::tryFrom((string) $field->type);

        return match ($type) {
            TemplateFieldType::Text, TemplateFieldType::Textarea, TemplateFieldType::Grid => 'text',
            default => 'distribution',
        };
    }

    /**
     * @param  Collection<int, TemplateField>  $fields
     * @return array<int, array{counts: array<string, int>, total: int, sum: float, min: float|null, max: float|null}>
     */
    private function emptyTallies(Collection $fields): array
    {
        $tallies = [];

        foreach ($fields as $field) {
            $counts = [];
            $type = TemplateFieldType::tryFrom((string) $field->type);

            if ($type === TemplateFieldType::Select || $type === TemplateFieldType::Multiselect) {
                foreach ($this->formEntryService->normalizeSelectOptions($field) as $option) {
                    $counts[$option] = 0;
                }
            }

            if ($type === TemplateFieldType::Boolean) {
                $counts = ['Yes' => 0, 'No' => 0];
            }

            if ($type === TemplateFieldType::Scale) {
                $scale = TemplateAnswerValidator::normalizeScaleConfig(
                    is_array($field->option_json) ? $field->option_json : null,
                );
                $span = $scale['step'] > 0 ? (int) (($scale['max'] - $scale['min']) / $scale['step']) : 99;

                if ($span <= 20) {
                    for ($value = $scale['min']; $value <= $scale['max']; $value += $scale['step']) {
                        $counts[(string) $value] = 0;
                    }
                }
            }

            $tallies[(int) $field->id] = [
                'counts' => $counts,
                'total' => 0,
                'sum' => 0.0,
                'min' => null,
                'max' => null,
            ];
        }

        return $tallies;
    }

    /**
     * @param  array{counts: array<string, int>, total: int, sum: float, min: float|null, max: float|null}  $tally
     */
    private function tally(TemplateField $field, string $raw, array &$tally): void
    {
        if (! $this->answerIsPresent($field, $raw)) {
            return;
        }

        $type = TemplateFieldType::tryFrom((string) $field->type);
        $tally['total']++;

        if ($type === TemplateFieldType::Multiselect) {
            foreach ($this->formEntryService->decodeMultiselectValue($raw) as $option) {
                $tally['counts'][$option] = ($tally['counts'][$option] ?? 0) + 1;
            }

            return;
        }

        if ($type === TemplateFieldType::Boolean) {
            $label = $raw === '1' ? 'Yes' : ($raw === '0' ? 'No' : $raw);
            $tally['counts'][$label] = ($tally['counts'][$label] ?? 0) + 1;

            return;
        }

        if ($type === TemplateFieldType::Number || $type === TemplateFieldType::Scale) {
            if (is_numeric($raw)) {
                $numeric = (float) $raw;
                $tally['sum'] += $numeric;
                $tally['min'] = $tally['min'] === null ? $numeric : min($tally['min'], $numeric);
                $tally['max'] = $tally['max'] === null ? $numeric : max($tally['max'], $numeric);
            }
        }

        $label = $type === TemplateFieldType::Date ? $this->dateLabel($raw) : $raw;
        $tally['counts'][$label] = ($tally['counts'][$label] ?? 0) + 1;
    }

    /**
     * @param  array{counts: array<string, int>, total: int, sum: float, min: float|null, max: float|null}  $tally
     */
    private function distributionSummary(TemplateField $field, int $number, array $tally): TemplateQuestionSummaryData
    {
        $type = TemplateFieldType::tryFrom((string) $field->type);
        $counts = $tally['counts'];

        if ($type === TemplateFieldType::Number && count($counts) > 8) {
            arsort($counts);
            $top = array_slice($counts, 0, 8, true);
            $rest = array_sum(array_slice($counts, 8, null, true));
            $counts = $top;

            if ($rest > 0) {
                $counts['Other'] = $rest;
            }
        }

        if ($type === TemplateFieldType::Date) {
            uksort($counts, function (string|int $left, string|int $right): int {
                $leftTs = strtotime((string) $left);
                $rightTs = strtotime((string) $right);

                if ($leftTs !== false && $rightTs !== false) {
                    return $leftTs <=> $rightTs;
                }

                return strcmp((string) $left, (string) $right);
            });

            if (count($counts) > 12) {
                $slice = array_slice($counts, -12, null, true);
                $rest = array_sum(array_slice($counts, 0, -12, true));
                $counts = $slice;

                if ($rest > 0) {
                    $counts = ['Earlier' => $rest] + $counts;
                }
            }
        }

        $buckets = [];

        foreach ($counts as $label => $count) {
            $buckets[] = [
                'label' => (string) $label,
                'count' => $count,
                'percent' => $tally['total'] > 0 ? (int) round(($count / $tally['total']) * 100) : 0,
            ];
        }

        $showStats = $type === TemplateFieldType::Number || $type === TemplateFieldType::Scale;

        return new TemplateQuestionSummaryData(
            fieldId: (int) $field->id,
            number: $number,
            label: (string) ($field->label !== '' ? $field->label : 'Untitled question'),
            typeLabel: $type?->builderMenuLabel() ?? 'Question',
            responseCount: $tally['total'],
            deactivated: $field->archived_at !== null,
            kind: 'distribution',
            buckets: $buckets,
            average: $showStats && $tally['total'] > 0 ? $this->formatStat($tally['sum'] / $tally['total']) : null,
            minimum: $showStats && $tally['min'] !== null ? $this->formatStat($tally['min']) : null,
            maximum: $showStats && $tally['max'] !== null ? $this->formatStat($tally['max']) : null,
            samples: [],
            sampleTotal: $tally['total'],
            samplePage: 1,
            sampleLastPage: 1,
            chartType: $this->chartType($type, count($buckets)),
        );
    }

    /**
     * @return 'doughnut'|'bar'|'line'
     */
    private function chartType(?TemplateFieldType $type, int $bucketCount): string
    {
        return match ($type) {
            TemplateFieldType::Boolean => 'doughnut',
            TemplateFieldType::Select, TemplateFieldType::Multiselect => $bucketCount <= 5 ? 'doughnut' : 'bar',
            TemplateFieldType::Date => 'line',
            TemplateFieldType::Scale, TemplateFieldType::Number => 'bar',
            default => $bucketCount <= 4 ? 'doughnut' : 'bar',
        };
    }

    /**
     * @param  LengthAwarePaginator<int, FormAnswer>  $page
     */
    private function textSummary(
        TemplateField $field,
        int $number,
        LengthAwarePaginator $page,
        int $perPage,
    ): TemplateQuestionSummaryData {
        $type = TemplateFieldType::tryFrom((string) $field->type);
        $samples = [];

        foreach ($page->items() as $answer) {
            if (! $answer instanceof FormAnswer || ! $this->answerIsPresent($field, (string) $answer->value)) {
                continue;
            }

            $name = trim((string) ($answer->formEntry?->patient?->fullName() ?? ''));
            $samples[] = [
                'patient' => $name !== '' ? $name : 'Unknown patient',
                'value' => $this->formEntryService->displayValue($field, (string) $answer->value),
            ];
        }

        $total = $page->total();

        return new TemplateQuestionSummaryData(
            fieldId: (int) $field->id,
            number: $number,
            label: (string) ($field->label !== '' ? $field->label : 'Untitled question'),
            typeLabel: $type?->builderMenuLabel() ?? 'Question',
            responseCount: $total,
            deactivated: $field->archived_at !== null,
            kind: 'text',
            buckets: [],
            average: null,
            minimum: null,
            maximum: null,
            samples: $samples,
            sampleTotal: $total,
            samplePage: $page->currentPage(),
            sampleLastPage: max(1, (int) ceil($total / max(1, $perPage))),
            chartType: 'none',
        );
    }

    private function answerIsPresent(TemplateField $field, string $raw): bool
    {
        if ($raw === '') {
            return false;
        }

        $type = TemplateFieldType::tryFrom((string) $field->type);

        if ($type === TemplateFieldType::Multiselect) {
            return $this->formEntryService->decodeMultiselectValue($raw) !== [];
        }

        if ($type === TemplateFieldType::Grid) {
            return $this->formEntryService->decodeGridValue($raw) !== [];
        }

        return true;
    }

    private function dateLabel(string $raw): string
    {
        $timestamp = strtotime($raw);

        if ($timestamp === false) {
            return $raw;
        }

        return date('M j, Y', $timestamp);
    }

    private function formatStat(float $value): string
    {
        if (abs($value - round($value)) < 0.05) {
            return (string) (int) round($value);
        }

        return number_format($value, 1, '.', '');
    }
}
