<?php

declare(strict_types=1);

namespace App\Domains\Templates\Support;

use App\Domains\Templates\Enums\TemplateFieldType;
use JsonException;

final class SurveyJsTemplateMapper
{
    /**
     * @param  list<array{id?: int|null, label: string, type: string, required: bool, option_json?: array<string, mixed>|null}>  $fields
     * @return array<string, mixed>
     */
    public function fromDraftFields(array $fields, string $title = ''): array
    {
        $elements = [];

        foreach ($fields as $index => $field) {
            $element = $this->mapFieldToElement($index, $field);

            if ($element !== null) {
                $elements[] = $element;
            }
        }

        $survey = [
            'showCompletedPage' => false,
            'showNavigationButtons' => false,
            'pages' => [
                [
                    'name' => 'page1',
                    'elements' => $elements,
                ],
            ],
        ];

        $trimmedTitle = trim($title);

        if ($trimmedTitle !== '') {
            $survey['title'] = $trimmedTitle;
        }

        return $survey;
    }

    /**
     * Map Livewire builder rows (options / scale_min) into SurveyJS JSON
     * without running save-time validation.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    public function fromBuilderRows(array $rows, string $title = ''): array
    {
        $fields = [];

        foreach ($rows as $row) {
            $fields[] = $this->normalizeBuilderRow(is_array($row) ? $row : []);
        }

        return $this->fromDraftFields($fields, $title);
    }

    /**
     * Survey JSON for the MIT designer canvas (no fill-out chrome).
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    public function forDesigner(array $rows): array
    {
        $survey = $this->fromBuilderRows($rows, '');
        unset($survey['title'], $survey['showCompletedPage'], $survey['showNavigationButtons']);

        return $survey;
    }

    /**
     * Map Creator / Form Library JSON back to Livewire builder rows.
     *
     * @param  array<string, mixed>  $surveyJson
     * @return list<array{id: int|null, label: string, type: string, required: bool, options: array<int, string>, scale_min: int, scale_max: int, scale_step: int}>
     */
    public function toBuilderRows(array $surveyJson): array
    {
        $rows = [];

        foreach ($this->flattenElements($surveyJson) as $element) {
            $row = $this->elementToBuilderRow($element);

            if ($row !== null) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * @param  list<array{id?: int|null, label: string, type: string, required: bool, option_json?: array<string, mixed>|null}>  $fields
     * @param  array<string, mixed>  $surveyData
     * @return array<int, string>
     */
    public function toAnswerStrings(array $fields, array $surveyData): array
    {
        $answers = [];

        foreach ($fields as $index => $field) {
            $type = TemplateFieldType::tryFrom((string) ($field['type'] ?? ''));

            if ($type === null || ! $type->isAnswerable()) {
                continue;
            }

            $name = $this->questionName($index, $field);
            $raw = $surveyData[$name] ?? null;
            $answers[$index] = $this->serializeSurveyValue($type, $raw);
        }

        return $answers;
    }

    public function fieldName(int $index): string
    {
        return 'field_'.$index;
    }

    public function questionName(int $index, array $field): string
    {
        $type = TemplateFieldType::tryFrom((string) ($field['type'] ?? ''));
        $isSection = $type === TemplateFieldType::Section;
        $id = $field['id'] ?? null;

        if (is_numeric($id) && (int) $id > 0) {
            return ($isSection ? 'section_' : 'field_').(int) $id;
        }

        return $isSection ? 'section_'.$index : $this->fieldName($index);
    }

    public function serializeValue(TemplateFieldType $type, mixed $raw): string
    {
        return $this->serializeSurveyValue($type, $raw);
    }

    /**
     * @param  list<array{id?: int|null, label: string, type: string, required: bool, option_json?: array<string, mixed>|null}>  $fields
     * @param  array<int, mixed>  $fillAnswers
     * @return array<string, mixed>
     */
    public function surveyDataFromFillAnswers(array $fields, array $fillAnswers): array
    {
        $data = [];

        foreach ($fields as $index => $field) {
            $type = TemplateFieldType::tryFrom((string) ($field['type'] ?? ''));

            if ($type === null || ! $type->isAnswerable()) {
                continue;
            }

            $id = (int) ($field['id'] ?? 0);
            $raw = $id > 0 ? ($fillAnswers[$id] ?? null) : null;

            if ($raw === null || $raw === '') {
                continue;
            }

            $name = $this->questionName($index, $field);
            $data[$name] = $this->toSurveyInputValue($type, $raw);
        }

        return $data;
    }

    private function toSurveyInputValue(TemplateFieldType $type, mixed $raw): mixed
    {
        if ($type === TemplateFieldType::Multiselect) {
            return is_array($raw) ? array_values($raw) : [];
        }

        if ($type === TemplateFieldType::Grid) {
            return is_array($raw) ? $raw : [];
        }

        if ($type === TemplateFieldType::Scale && is_numeric($raw)) {
            return (int) $raw;
        }

        if ($type === TemplateFieldType::Number && is_numeric($raw)) {
            return $raw + 0;
        }

        return $raw;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{id: int|null, label: string, type: string, required: bool, option_json: array<string, mixed>|null}
     */
    private function normalizeBuilderRow(array $row): array
    {
        $type = TemplateFieldType::tryFrom((string) ($row['type'] ?? ''));
        $label = trim((string) ($row['label'] ?? ''));
        $optionJson = is_array($row['option_json'] ?? null) ? $row['option_json'] : null;

        if ($optionJson === null && $type?->bearsOptions()) {
            $options = array_values(array_filter(
                array_map(static fn ($option): string => trim((string) $option), $row['options'] ?? []),
                static fn (string $option): bool => $option !== '',
            ));
            $optionJson = ['options' => $options];
        }

        if ($optionJson === null && $type?->bearsScaleConfig()) {
            $optionJson = [
                'min' => (int) ($row['scale_min'] ?? 0),
                'max' => (int) ($row['scale_max'] ?? 10),
                'step' => max(1, (int) ($row['scale_step'] ?? 1)),
            ];
        }

        if ($optionJson === null && $type?->bearsGridConfig()) {
            $optionJson = [
                'rows' => is_array($row['grid_rows'] ?? null) ? $row['grid_rows'] : [],
                'columns' => is_array($row['grid_columns'] ?? null) ? $row['grid_columns'] : [],
                'input' => is_array($row['grid_input'] ?? null)
                    ? $row['grid_input']
                    : ['type' => 'number', 'min' => 0, 'max' => 100, 'suffix' => null],
            ];
        }

        if ($label === '') {
            $label = $type === TemplateFieldType::Section ? 'Untitled section' : 'Untitled question';
        }

        return [
            'id' => isset($row['id']) ? (int) $row['id'] : null,
            'label' => $label,
            'type' => $type?->value ?? TemplateFieldType::Text->value,
            'required' => $type === TemplateFieldType::Section ? false : (bool) ($row['required'] ?? false),
            'option_json' => $optionJson,
        ];
    }

    /**
     * @param  array<string, mixed>  $element
     * @param  array<string, mixed>  $field
     * @return array<string, mixed>
     */
    private function withFieldId(array $element, array $field): array
    {
        $id = $field['id'] ?? null;

        if ($id !== null && (int) $id > 0) {
            $element['theralinkFieldId'] = (int) $id;
        }

        return $element;
    }

    /**
     * @param  array<string, mixed>  $surveyJson
     * @return list<array<string, mixed>>
     */
    private function flattenElements(array $surveyJson): array
    {
        $pages = $surveyJson['pages'] ?? [];

        if ((! is_array($pages) || $pages === []) && isset($surveyJson['elements']) && is_array($surveyJson['elements'])) {
            $pages = [['elements' => $surveyJson['elements']]];
        }

        $flat = [];

        foreach (is_array($pages) ? $pages : [] as $page) {
            if (! is_array($page)) {
                continue;
            }

            $this->collectElements(is_array($page['elements'] ?? null) ? $page['elements'] : [], $flat);
        }

        return $flat;
    }

    /**
     * @param  list<mixed>  $elements
     * @param  list<array<string, mixed>>  $flat
     */
    private function collectElements(array $elements, array &$flat): void
    {
        foreach ($elements as $element) {
            if (! is_array($element)) {
                continue;
            }

            $type = (string) ($element['type'] ?? '');

            if ($type === 'panel' || $type === 'paneldynamic') {
                $title = trim((string) ($element['title'] ?? ''));

                if ($title !== '') {
                    $flat[] = [
                        'type' => 'html',
                        'title' => $title,
                        'theralinkFieldId' => $element['theralinkFieldId'] ?? null,
                        'html' => '',
                    ];
                }

                $this->collectElements(is_array($element['elements'] ?? null) ? $element['elements'] : [], $flat);

                continue;
            }

            $flat[] = $element;
        }
    }

    /**
     * @param  array<string, mixed>  $element
     * @return array{id: int|null, label: string, type: string, required: bool, options: array<int, string>, scale_min: int, scale_max: int, scale_step: int}|null
     */
    private function elementToBuilderRow(array $element): ?array
    {
        $mappedType = $this->mapElementType($element);

        if ($mappedType === null) {
            return null;
        }

        $label = trim((string) ($element['title'] ?? ''));

        if ($label === '' && $mappedType === TemplateFieldType::Section) {
            $label = trim(html_entity_decode(
                strip_tags((string) ($element['html'] ?? '')),
                ENT_QUOTES | ENT_HTML5,
                'UTF-8',
            ));
        }

        $id = $element['theralinkFieldId'] ?? null;
        $id = is_numeric($id) && (int) $id > 0 ? (int) $id : null;

        $options = [];
        $scaleMin = 0;
        $scaleMax = 10;
        $scaleStep = 1;

        if ($mappedType->bearsOptions()) {
            $options = $this->choiceLabels($element['choices'] ?? []);
        }

        if ($mappedType->bearsScaleConfig()) {
            $scaleMin = (int) ($element['rateMin'] ?? 0);
            $scaleMax = (int) ($element['rateMax'] ?? 10);
            $scaleStep = max(1, (int) ($element['rateStep'] ?? 1));
        }

        return [
            'id' => $id,
            'label' => $label,
            'type' => $mappedType->value,
            'required' => $mappedType === TemplateFieldType::Section
                ? false
                : (bool) ($element['isRequired'] ?? false),
            'options' => $options,
            'scale_min' => $scaleMin,
            'scale_max' => $scaleMax,
            'scale_step' => $scaleStep,
        ];
    }

    /**
     * @param  array<string, mixed>  $element
     */
    private function mapElementType(array $element): ?TemplateFieldType
    {
        $type = (string) ($element['type'] ?? '');
        $inputType = (string) ($element['inputType'] ?? '');

        return match ($type) {
            'html' => TemplateFieldType::Section,
            'comment' => TemplateFieldType::Textarea,
            'dropdown' => TemplateFieldType::Select,
            'checkbox' => TemplateFieldType::Multiselect,
            'rating' => TemplateFieldType::Scale,
            'boolean' => TemplateFieldType::Boolean,
            'matrixdropdown' => TemplateFieldType::Grid,
            'radiogroup' => $this->isYesNoRadiogroup($element)
                ? TemplateFieldType::Boolean
                : TemplateFieldType::Select,
            'text' => match ($inputType) {
                'number' => TemplateFieldType::Number,
                'date' => TemplateFieldType::Date,
                default => TemplateFieldType::Text,
            },
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $element
     */
    private function isYesNoRadiogroup(array $element): bool
    {
        $choices = $element['choices'] ?? [];

        if (! is_array($choices) || count($choices) !== 2) {
            return false;
        }

        $values = [];

        foreach ($choices as $choice) {
            $values[] = is_array($choice)
                ? (string) ($choice['value'] ?? '')
                : (string) $choice;
        }

        sort($values);

        return $values === ['0', '1'];
    }

    /**
     * @return list<string>
     */
    private function choiceLabels(mixed $choices): array
    {
        if (! is_array($choices)) {
            return [];
        }

        $labels = [];

        foreach ($choices as $choice) {
            if (is_string($choice) || is_int($choice) || is_float($choice)) {
                $label = trim((string) $choice);
            } elseif (is_array($choice)) {
                $label = trim((string) ($choice['text'] ?? $choice['value'] ?? ''));
            } else {
                $label = '';
            }

            if ($label !== '') {
                $labels[] = $label;
            }
        }

        return $labels;
    }

    /**
     * @param  array{id?: int|null, label: string, type: string, required: bool, option_json?: array<string, mixed>|null}  $field
     * @return array<string, mixed>|null
     */
    private function mapFieldToElement(int $index, array $field): ?array
    {
        $type = TemplateFieldType::tryFrom((string) ($field['type'] ?? ''));

        if ($type === null) {
            return null;
        }

        $label = (string) ($field['label'] ?? '');
        $required = (bool) ($field['required'] ?? false);
        $optionJson = is_array($field['option_json'] ?? null) ? $field['option_json'] : null;

        if ($type === TemplateFieldType::Section) {
            return $this->withFieldId([
                'type' => 'html',
                'name' => $this->questionName($index, $field),
                'title' => $label,
                'html' => sprintf(
                    '<div class="tpl-survey-section"><p class="tpl-survey-section__eyebrow">Section</p><h3 class="tpl-survey-section__title">%s</h3></div>',
                    htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                ),
            ], $field);
        }

        $element = $this->withFieldId([
            'name' => $this->questionName($index, $field),
            'title' => $label,
            'isRequired' => $required,
        ], $field);

        return match ($type) {
            TemplateFieldType::Text => $element + [
                'type' => 'text',
                'maxLength' => TemplateAnswerValidator::TEXT_MAX_LENGTH,
            ],
            TemplateFieldType::Number => $element + [
                'type' => 'text',
                'inputType' => 'number',
            ],
            TemplateFieldType::Textarea => $element + [
                'type' => 'comment',
                'maxLength' => TemplateAnswerValidator::TEXTAREA_MAX_LENGTH,
            ],
            TemplateFieldType::Select => $element + [
                'type' => 'dropdown',
                'choices' => TemplateAnswerValidator::normalizeSelectOptions($optionJson),
            ],
            TemplateFieldType::Boolean => $element + [
                'type' => 'radiogroup',
                'choices' => [
                    ['value' => '1', 'text' => 'Yes'],
                    ['value' => '0', 'text' => 'No'],
                ],
            ],
            TemplateFieldType::Date => $element + [
                'type' => 'text',
                'inputType' => 'date',
            ],
            TemplateFieldType::Multiselect => $element + [
                'type' => 'checkbox',
                'choices' => TemplateAnswerValidator::normalizeSelectOptions($optionJson),
            ],
            TemplateFieldType::Scale => $this->mapScaleElement($element, $optionJson),
            TemplateFieldType::Grid => $this->mapGridElement($element, $optionJson),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $element
     * @param  array<string, mixed>|null  $optionJson
     * @return array<string, mixed>
     */
    private function mapScaleElement(array $element, ?array $optionJson): array
    {
        $config = TemplateAnswerValidator::normalizeScaleConfig($optionJson);

        return $element + [
            'type' => 'rating',
            'rateMin' => $config['min'],
            'rateMax' => $config['max'],
            'rateStep' => $config['step'],
            'displayMode' => $this->scaleDisplayMode($config['min'], $config['max'], $config['step']),
        ];
    }

    private function scaleDisplayMode(int $min, int $max, int $step): string
    {
        $safeStep = max(1, $step);
        $count = (int) floor(($max - $min) / $safeStep) + 1;

        // SurveyJS button rating is hard-capped; use dropdown for wide ranges.
        return $count > 20 ? 'dropdown' : 'buttons';
    }

    /**
     * @param  array<string, mixed>  $element
     * @param  array<string, mixed>|null  $optionJson
     * @return array<string, mixed>
     */
    private function mapGridElement(array $element, ?array $optionJson): array
    {
        $config = TemplateAnswerValidator::normalizeGridConfig($optionJson);
        $min = $config['input']['min'];
        $max = $config['input']['max'];

        $columns = array_values(array_map(
            static fn (array $column): array => [
                'name' => $column['key'],
                'title' => $column['label'] !== '' ? $column['label'] : $column['key'],
                'cellType' => 'text',
                'inputType' => 'number',
                'min' => $min,
                'max' => $max,
            ],
            $config['columns'],
        ));

        $rows = array_values(array_map(
            static fn (array $row): array => [
                'value' => $row['key'],
                'text' => $row['label'] !== '' ? $row['label'] : $row['key'],
            ],
            $config['rows'],
        ));

        return $element + [
            'type' => 'matrixdropdown',
            'columns' => $columns,
            'rows' => $rows,
        ];
    }

    private function serializeSurveyValue(TemplateFieldType $type, mixed $raw): string
    {
        if ($type === TemplateFieldType::Multiselect) {
            return $this->encodeJsonList($raw);
        }

        if ($type === TemplateFieldType::Grid) {
            return $this->encodeGridValue($raw);
        }

        if ($raw === null || $raw === '') {
            return '';
        }

        if (is_bool($raw)) {
            return $raw ? '1' : '0';
        }

        if (is_int($raw) || is_float($raw)) {
            if (is_float($raw) && floor($raw) === $raw) {
                return (string) (int) $raw;
            }

            return (string) $raw;
        }

        return (string) $raw;
    }

    private function encodeJsonList(mixed $raw): string
    {
        if ($raw === null || $raw === '' || $raw === []) {
            return '[]';
        }

        if (! is_array($raw)) {
            return '[]';
        }

        $selected = array_values(array_filter(
            array_map(static fn ($item): string => (string) $item, $raw),
            static fn (string $item): bool => $item !== '',
        ));

        try {
            return json_encode($selected, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return '[]';
        }
    }

    private function encodeGridValue(mixed $raw): string
    {
        if ($raw === null || $raw === '' || $raw === []) {
            return '{}';
        }

        if (! is_array($raw)) {
            return '{}';
        }

        $encoded = [];

        foreach ($raw as $rowKey => $cells) {
            if (! is_array($cells)) {
                continue;
            }

            $row = [];

            foreach ($cells as $columnKey => $cellValue) {
                if ($cellValue === null || $cellValue === '') {
                    continue;
                }

                $row[(string) $columnKey] = is_scalar($cellValue) ? (string) $cellValue : '';
            }

            if ($row !== []) {
                $encoded[(string) $rowKey] = $row;
            }
        }

        if ($encoded === []) {
            return '{}';
        }

        try {
            return json_encode($encoded, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return '{}';
        }
    }
}
