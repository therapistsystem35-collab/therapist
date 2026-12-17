<?php

declare(strict_types=1);

namespace App\Domains\Templates\Services;

use App\Core\Support\DisplayDate;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Sessions\Services\PainProgressionService;
use App\Domains\Templates\Enums\TemplateType;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;
use App\Domains\Templates\Support\PhysicalExamSystemTemplates;
use App\Domains\Templates\Support\SystemTemplateText;
use App\Domains\Templates\Support\TemplateAnswerValidator;
use Illuminate\Support\Collection;

/**
 * The Progress tab of the physio case page: the pain series (as on Overview) and every filled, active ROM Assessment and
 * Muscle Strength Assessment form of the case, case level and session level, oldest first, with values as numbers. A
 * blank or non-numeric cell is null (never 0), so the chart draws a gap. Row and column labels follow the request's
 * locale. Read-only.
 */
final class CaseProgressService
{
    public function __construct(
        private readonly PainProgressionService $pain,
    ) {}

    /**
     * @param  Collection<int, WorkoutSession>  $sessions  the case's sessions with `case_ordinal` (SessionService::listForCase)
     * @return array<string, mixed>
     */
    public function build(Injury $case, Collection $sessions): array
    {
        $ordinals = $sessions->mapWithKeys(static fn (WorkoutSession $session): array => [(int) $session->id => (int) $session->getAttribute('case_ordinal')]);
        $sessionIds = WorkoutSession::query()->where('injury_id', (int) $case->id)->pluck('id')->map(static fn ($id): int => (int) $id)->all();

        return [
            'pain' => $this->pain->buildChartPayload($sessions),
            'rom' => $this->series(PhysicalExamSystemTemplates::ROM_NAME, PhysicalExamSystemTemplates::ROM_FIELD_KEY, (int) $case->id, $sessionIds, $ordinals),
            'strength' => $this->series(PhysicalExamSystemTemplates::STRENGTH_NAME, PhysicalExamSystemTemplates::STRENGTH_FIELD_KEY, (int) $case->id, $sessionIds, $ordinals),
        ];
    }

    /**
     * @param  list<int>  $sessionIds
     * @param  Collection<int, int>  $ordinals
     * @return array<string, mixed>
     */
    private function series(string $templateName, string $fieldKey, int $caseId, array $sessionIds, Collection $ordinals): array
    {
        $template = Template::query()
            ->with('fields')
            ->where('type', TemplateType::System->value)
            ->whereNull('user_id')
            ->where('name', $templateName)
            ->first();

        /** @var TemplateField|null $field */
        $field = $template?->fields->firstWhere('field_key', $fieldKey);

        if ($template === null || $field === null) {
            return ['available' => false, 'template_name' => $templateName, 'rows' => [], 'columns' => [], 'min' => 0, 'max' => 0, 'unit' => '', 'entries' => []];
        }

        $config = TemplateAnswerValidator::normalizeGridConfig(SystemTemplateText::optionJson($template, is_array($field->option_json) ? $field->option_json : null));

        $entries = FormEntry::query()
            ->with(['answers' => static fn ($query) => $query->where('template_field_id', (int) $field->id)])
            ->where('template_id', (int) $template->id)
            ->where('is_active', true)
            ->whereNotNull('filled_at')
            ->where(static function ($query) use ($caseId, $sessionIds): void {
                $query->where(static fn ($inner) => $inner->where('injury_id', $caseId)->whereNull('session_id'));

                if ($sessionIds !== []) {
                    $query->orWhereIn('session_id', $sessionIds);
                }
            })
            ->orderBy('filled_at')
            ->orderBy('id')
            ->get();

        return [
            'available' => true,
            'template_name' => SystemTemplateText::name($template),
            'rows' => array_map(static fn (array $row): array => ['key' => (string) $row['key'], 'label' => (string) $row['label']], $config['rows']),
            'columns' => array_map(static fn (array $column): array => ['key' => (string) $column['key'], 'label' => (string) $column['label']], $config['columns']),
            'min' => $config['input']['min'],
            'max' => $config['input']['max'],
            'unit' => (string) ($config['input']['suffix'] ?? ''),
            'entries' => $entries->map(fn (FormEntry $entry): array => [
                'filled_at' => $entry->filled_at?->toIso8601String(),
                'date' => $entry->filled_at?->format('Y-m-d'),
                'date_label' => $entry->filled_at?->format(DisplayDate::PADDED),
                'session_ordinal' => $entry->session_id !== null ? ($ordinals->get((int) $entry->session_id)) : null,
                'values' => $this->numbers($config, (string) ($entry->answers->first()?->value ?? '')),
            ])->values()->all(),
        ];
    }

    /**
     * Every row × column of the field, as a number or null.
     *
     * @param  array{rows: list<array{key: string}>, columns: list<array{key: string}>}  $config
     * @return array<string, array<string, float|int|null>>
     */
    private function numbers(array $config, string $raw): array
    {
        $decoded = TemplateAnswerValidator::decodeGridValue($raw);
        $values = [];

        foreach ($config['rows'] as $row) {
            foreach ($config['columns'] as $column) {
                $cell = trim((string) ($decoded[$row['key']][$column['key']] ?? ''));
                $values[$row['key']][$column['key']] = is_numeric($cell) ? $cell + 0 : null;
            }
        }

        return $values;
    }
}
