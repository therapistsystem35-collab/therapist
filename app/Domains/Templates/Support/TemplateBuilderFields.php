<?php

declare(strict_types=1);

namespace App\Domains\Templates\Support;

use App\Domains\Templates\Enums\TemplateFieldType;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;
use Illuminate\Validation\ValidationException;

/**
 * The template builder's field rows: the blank row, a row read back from a saved field, and the
 * validation that turns submitted rows into the normalized shape TemplateService persists.
 * Stateless: no repository, no audit.
 */
final class TemplateBuilderFields
{
    /**
     * @return array{id: int|null, uid: string, label: string, type: string, required: bool, options: array<int, string>, scale_min: int, scale_max: int, scale_step: int, grid_rows: list<array{key: string, label: string}>, grid_columns: list<array{key: string, label: string}>, grid_input: array{type: string, min: int, max: int, suffix: string|null}}
     */
    public static function emptyRow(): array
    {
        return [
            'id' => null,
            'uid' => bin2hex(random_bytes(8)),
            'label' => '',
            'type' => TemplateFieldType::Text->value,
            'required' => false,
            'options' => [],
            'scale_min' => 0,
            'scale_max' => 10,
            'scale_step' => 1,
            'grid_rows' => [],
            'grid_columns' => [],
            'grid_input' => ['type' => 'number', 'min' => 0, 'max' => 100, 'suffix' => null],
            'archived' => false,
        ];
    }

    /**
     * @return array{id: int|null, uid: string, label: string, type: string, required: bool, options: array<int, string>, scale_min: int, scale_max: int, scale_step: int, grid_rows: list<array{key: string, label: string}>, grid_columns: list<array{key: string, label: string}>, grid_input: array{type: string, min: int, max: int, suffix: string|null}}
     */
    public static function rowFromModel(TemplateField $field): array
    {
        $row = self::emptyRow();
        $optionJson = is_array($field->option_json) ? $field->option_json : null;
        $type = TemplateFieldType::tryFrom((string) $field->type);
        $row['id'] = (int) $field->id;
        $row['label'] = (string) $field->label;
        $row['type'] = (string) $field->type;
        $row['required'] = (bool) $field->required;
        $row['archived'] = $field->archived_at !== null;

        if ($type?->bearsOptions()) {
            $row['options'] = TemplateAnswerValidator::normalizeSelectOptions($optionJson);
        }

        if ($type?->bearsScaleConfig()) {
            $scale = TemplateAnswerValidator::normalizeScaleConfig($optionJson);
            $row['scale_min'] = $scale['min'];
            $row['scale_max'] = $scale['max'];
            $row['scale_step'] = $scale['step'];
        }

        if ($type?->bearsGridConfig()) {
            $grid = TemplateAnswerValidator::normalizeGridConfig($optionJson);
            $row['grid_rows'] = $grid['rows'];
            $row['grid_columns'] = $grid['columns'];
            $row['grid_input'] = $grid['input'];
        }

        return $row;
    }

    /**
     * @return list<array{id: int|null, label: string, type: string, required: bool, options: array<int, string>, scale_min: int, scale_max: int, scale_step: int}>
     */
    public static function rowsFromTemplate(Template $template): array
    {
        return $template->fields
            ->map(static fn (TemplateField $field): array => self::rowFromModel($field))
            ->values()
            ->all();
    }

    public static function normalize(array $fields): array
    {
        if ($fields === []) {
            throw ValidationException::withMessages([
                'newTemplate_fields' => 'Add at least one field.',
            ]);
        }

        $normalized = [];
        $errors = [];

        foreach ($fields as $index => $field) {
            $type = TemplateFieldType::tryFrom((string) ($field['type'] ?? ''));

            if ($type === null || $type === TemplateFieldType::Grid) {
                $errors["newTemplate_fields.{$index}.type"] = 'The selected field type is invalid.';

                continue;
            }

            $label = trim((string) ($field['label'] ?? ''));
            $fieldErrors = [];

            if ($label === '') {
                $fieldErrors["newTemplate_fields.{$index}.label"] = 'The label field is required.';
            } elseif (strlen($label) > TemplateAnswerValidator::LABEL_MAX_LENGTH) {
                $fieldErrors["newTemplate_fields.{$index}.label"] = sprintf(
                    'The label may not be greater than %d characters.',
                    TemplateAnswerValidator::LABEL_MAX_LENGTH,
                );
            }

            $required = $type === TemplateFieldType::Section
                ? false
                : (bool) ($field['required'] ?? false);

            $optionJson = null;

            if ($type->bearsOptions()) {
                $options = array_values(array_filter(
                    array_map(
                        static fn ($option): string => trim((string) $option),
                        $field['options'] ?? [],
                    ),
                    static fn (string $option): bool => $option !== '',
                ));

                if ($options === []) {
                    $fieldErrors["newTemplate_fields.{$index}.options"] = 'Select fields need at least one option.';
                } elseif (count($options) > TemplateAnswerValidator::OPTIONS_MAX_COUNT) {
                    $fieldErrors["newTemplate_fields.{$index}.options"] = sprintf(
                        'Select fields may have at most %d options.',
                        TemplateAnswerValidator::OPTIONS_MAX_COUNT,
                    );
                } else {
                    foreach ($options as $option) {
                        if (strlen($option) > TemplateAnswerValidator::OPTION_MAX_LENGTH) {
                            $fieldErrors["newTemplate_fields.{$index}.options"] = sprintf(
                                'Each option may not be greater than %d characters.',
                                TemplateAnswerValidator::OPTION_MAX_LENGTH,
                            );

                            break;
                        }
                    }
                }

                $optionJson = ['options' => $options];
            }

            if ($type->bearsScaleConfig()) {
                $min = (int) ($field['scale_min'] ?? 0);
                $max = (int) ($field['scale_max'] ?? 10);
                $step = (int) ($field['scale_step'] ?? 1);

                if ($step < TemplateAnswerValidator::SCALE_STEP_MIN) {
                    $fieldErrors["newTemplate_fields.{$index}.scale_step"] = sprintf(
                        'Scale step must be at least %d.',
                        TemplateAnswerValidator::SCALE_STEP_MIN,
                    );
                } elseif ($step > TemplateAnswerValidator::SCALE_STEP_MAX) {
                    $fieldErrors["newTemplate_fields.{$index}.scale_step"] = sprintf(
                        'Scale step may not be greater than %d.',
                        TemplateAnswerValidator::SCALE_STEP_MAX,
                    );
                }

                if ($min < TemplateAnswerValidator::SCALE_VALUE_MIN || $min > TemplateAnswerValidator::SCALE_VALUE_MAX) {
                    $fieldErrors["newTemplate_fields.{$index}.scale_min"] = sprintf(
                        'Scale minimum must be between %d and %d.',
                        TemplateAnswerValidator::SCALE_VALUE_MIN,
                        TemplateAnswerValidator::SCALE_VALUE_MAX,
                    );
                }

                if ($max < TemplateAnswerValidator::SCALE_VALUE_MIN || $max > TemplateAnswerValidator::SCALE_VALUE_MAX) {
                    $fieldErrors["newTemplate_fields.{$index}.scale_max"] = sprintf(
                        'Scale maximum must be between %d and %d.',
                        TemplateAnswerValidator::SCALE_VALUE_MIN,
                        TemplateAnswerValidator::SCALE_VALUE_MAX,
                    );
                } elseif ($max < $min) {
                    $fieldErrors["newTemplate_fields.{$index}.scale_max"] = 'Scale maximum must be greater than or equal to minimum.';
                }

                $optionJson = [
                    'min' => $min,
                    'max' => $max,
                    'step' => $step,
                ];
            }

            if ($fieldErrors !== []) {
                $errors = [...$errors, ...$fieldErrors];

                continue;
            }

            $normalized[] = [
                'id' => isset($field['id']) ? (int) $field['id'] : null,
                'label' => $label,
                'type' => $type->value,
                'required' => $required,
                'option_json' => $optionJson,
                'archived' => (bool) ($field['archived'] ?? false),
            ];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $normalized;
    }
}
