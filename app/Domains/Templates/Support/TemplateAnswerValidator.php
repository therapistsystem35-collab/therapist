<?php

declare(strict_types=1);

namespace App\Domains\Templates\Support;

use App\Domains\Templates\Enums\TemplateFieldType;
use App\Domains\Templates\Exceptions\FormEntryAnswerCannotBeSavedException;
use Illuminate\Support\Str;

final class TemplateAnswerValidator
{
    public const TEXT_MAX_LENGTH = 255;

    public const TEXTAREA_MAX_LENGTH = 5000;

    public const LABEL_MAX_LENGTH = 255;

    public const OPTION_MAX_LENGTH = 255;

    public const OPTIONS_MAX_COUNT = 50;

    public const SCALE_VALUE_MIN = -100;

    public const SCALE_VALUE_MAX = 1000;

    public const SCALE_STEP_MIN = 1;

    public const SCALE_STEP_MAX = 100;

    /**
     * @param  array<string, mixed>|null  $optionJson
     */
    public static function assert(
        TemplateFieldType $type,
        bool $required,
        string $label,
        ?array $optionJson,
        string $value,
    ): void {
        if (! $type->isAnswerable()) {
            throw FormEntryAnswerCannotBeSavedException::invalidValue(
                sprintf('"%s" cannot be saved.', $label),
            );
        }

        if ($type === TemplateFieldType::Multiselect) {
            self::assertMultiselect($required, $label, $optionJson, $value);

            return;
        }

        if ($type === TemplateFieldType::Grid) {
            self::assertGrid($required, $label, $optionJson, $value);

            return;
        }

        if ($value === '') {
            if ($required) {
                throw FormEntryAnswerCannotBeSavedException::invalidValue(
                    sprintf('"%s" is required.', $label),
                );
            }

            return;
        }

        match ($type) {
            TemplateFieldType::Number => self::assertNumber($label, $value),
            TemplateFieldType::Scale => self::assertScale($label, $optionJson, $value),
            TemplateFieldType::Date => self::assertDate($label, $value),
            TemplateFieldType::Boolean => self::assertBoolean($label, $value),
            TemplateFieldType::Select => self::assertSelect($label, $optionJson, $value),
            TemplateFieldType::Text => self::assertMaxLength($label, $value, self::TEXT_MAX_LENGTH),
            TemplateFieldType::Textarea => self::assertMaxLength($label, $value, self::TEXTAREA_MAX_LENGTH),
            default => throw FormEntryAnswerCannotBeSavedException::invalidValue(
                sprintf('Unsupported field type "%s".', $type->value),
            ),
        };
    }

    /**
     * @param  array<string, mixed>|null  $optionJson
     * @return list<string>
     */
    public static function normalizeSelectOptions(?array $optionJson): array
    {
        if ($optionJson === null) {
            return [];
        }

        $raw = $optionJson;

        if (isset($optionJson['options']) && is_array($optionJson['options'])) {
            $raw = $optionJson['options'];
        } elseif (isset($optionJson['choices']) && is_array($optionJson['choices'])) {
            $raw = $optionJson['choices'];
        }

        $labels = [];

        foreach ($raw as $option) {
            $label = self::stringifySelectOption($option);

            if ($label !== '') {
                $labels[] = $label;
            }
        }

        return array_values($labels);
    }

    private static function stringifySelectOption(mixed $option): string
    {
        if (is_string($option) || is_int($option) || is_float($option)) {
            return trim((string) $option);
        }

        if (! is_array($option)) {
            return '';
        }

        foreach (['label', 'text', 'value', 'name'] as $key) {
            if (! isset($option[$key]) || (! is_string($option[$key]) && ! is_numeric($option[$key]))) {
                continue;
            }

            $label = trim((string) $option[$key]);

            if ($label !== '') {
                return $label;
            }
        }

        return '';
    }

    /**
     * @param  array<string, mixed>|null  $optionJson
     * @return array{min: int, max: int, step: int}
     */
    public static function normalizeScaleConfig(?array $optionJson): array
    {
        if ($optionJson === null) {
            return ['min' => 0, 'max' => 10, 'step' => 1];
        }

        $min = (int) ($optionJson['min'] ?? 0);
        $max = (int) ($optionJson['max'] ?? 10);
        $step = (int) ($optionJson['step'] ?? 1);

        if ($step < 1) {
            $step = 1;
        }

        if ($max < $min) {
            $max = $min;
        }

        return [
            'min' => $min,
            'max' => $max,
            'step' => $step,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $optionJson
     * @return array{rows: list<array{key: string, label: string}>, columns: list<array{key: string, label: string}>, input: array{type: string, min: int, max: int, suffix: string|null}}
     */
    public static function normalizeGridConfig(?array $optionJson): array
    {
        if ($optionJson === null) {
            return [
                'rows' => [],
                'columns' => [],
                'input' => ['type' => 'number', 'min' => 0, 'max' => 100, 'suffix' => null],
            ];
        }

        $normalizeEntries = static function (mixed $entries): array {
            if (! is_array($entries)) {
                return [];
            }

            $normalized = [];

            foreach ($entries as $index => $entry) {
                if (is_string($entry) || is_int($entry) || is_float($entry)) {
                    $label = trim((string) $entry);

                    if ($label === '') {
                        continue;
                    }

                    $normalized[] = [
                        'key' => Str::slug($label, '_') !== '' ? Str::slug($label, '_') : (string) $index,
                        'label' => $label,
                    ];

                    continue;
                }

                if (! is_array($entry)) {
                    continue;
                }

                $label = trim((string) ($entry['label'] ?? $entry['text'] ?? $entry['name'] ?? ''));
                $key = trim((string) ($entry['key'] ?? $entry['value'] ?? ''));

                if ($key === '' && $label !== '') {
                    $key = Str::slug($label, '_') !== '' ? Str::slug($label, '_') : (string) $index;
                }

                if ($key === '' && $label === '') {
                    continue;
                }

                $normalized[] = [
                    'key' => $key,
                    'label' => $label !== '' ? $label : $key,
                ];
            }

            return $normalized;
        };

        $input = is_array($optionJson['input'] ?? null) ? $optionJson['input'] : [];

        return [
            'rows' => $normalizeEntries($optionJson['rows'] ?? []),
            'columns' => $normalizeEntries($optionJson['columns'] ?? []),
            'input' => [
                'type' => (string) ($input['type'] ?? 'number'),
                'min' => (int) ($input['min'] ?? 0),
                'max' => (int) ($input['max'] ?? 100),
                'suffix' => isset($input['suffix']) ? (string) $input['suffix'] : null,
            ],
        ];
    }

    /**
     * @return list<string>
     */
    public static function decodeMultiselectValue(string $value): array
    {
        if ($value === '' || $value === '[]') {
            return [];
        }

        $decoded = json_decode($value, true);

        if (! is_array($decoded)) {
            return [];
        }

        return array_values(array_filter(
            array_map(static fn ($item): string => (string) $item, $decoded),
            static fn (string $item): bool => $item !== '',
        ));
    }

    /**
     * @return array<string, array<string, string>>
     */
    public static function decodeGridValue(string $value): array
    {
        if ($value === '' || $value === '{}') {
            return [];
        }

        $decoded = json_decode($value, true);

        if (! is_array($decoded)) {
            return [];
        }

        $result = [];

        foreach ($decoded as $rowKey => $cells) {
            if (! is_array($cells)) {
                continue;
            }

            $result[(string) $rowKey] = array_map(
                static fn ($cellValue): string => (string) $cellValue,
                $cells,
            );
        }

        return $result;
    }

    private static function assertMaxLength(string $label, string $value, int $maxLength): void
    {
        if (mb_strlen($value) > $maxLength) {
            throw FormEntryAnswerCannotBeSavedException::invalidValue(
                sprintf('"%s" may not exceed %d characters.', $label, $maxLength),
            );
        }
    }

    private static function assertNumber(string $label, string $value): void
    {
        if (! is_numeric($value)) {
            throw FormEntryAnswerCannotBeSavedException::invalidValue(
                sprintf('"%s" must be a number.', $label),
            );
        }
    }

    private static function assertDate(string $label, string $value): void
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            throw FormEntryAnswerCannotBeSavedException::invalidValue(
                sprintf('"%s" must be a valid date.', $label),
            );
        }
    }

    private static function assertBoolean(string $label, string $value): void
    {
        if (! in_array($value, ['0', '1'], true)) {
            throw FormEntryAnswerCannotBeSavedException::invalidValue(
                sprintf('"%s" must be yes or no.', $label),
            );
        }
    }

    /**
     * @param  array<string, mixed>|null  $optionJson
     */
    private static function assertSelect(string $label, ?array $optionJson, string $value): void
    {
        $options = self::normalizeSelectOptions($optionJson);

        if ($options !== [] && ! in_array($value, $options, true)) {
            throw FormEntryAnswerCannotBeSavedException::invalidValue(
                sprintf('"%s" must be one of the allowed options.', $label),
            );
        }
    }

    /**
     * @param  array<string, mixed>|null  $optionJson
     */
    private static function assertMultiselect(bool $required, string $label, ?array $optionJson, string $value): void
    {
        if ($value === '' || $value === '[]') {
            if ($required) {
                throw FormEntryAnswerCannotBeSavedException::invalidValue(
                    sprintf('"%s" is required.', $label),
                );
            }

            return;
        }

        $selected = self::decodeMultiselectValue($value);
        $options = self::normalizeSelectOptions($optionJson);

        foreach ($selected as $item) {
            if ($options !== [] && ! in_array($item, $options, true)) {
                throw FormEntryAnswerCannotBeSavedException::invalidValue(
                    sprintf('"%s" contains an invalid option.', $label),
                );
            }
        }
    }

    /**
     * @param  array<string, mixed>|null  $optionJson
     */
    private static function assertGrid(bool $required, string $label, ?array $optionJson, string $value): void
    {
        if ($value === '' || $value === '{}') {
            if ($required) {
                throw FormEntryAnswerCannotBeSavedException::invalidValue(
                    sprintf('"%s" is required.', $label),
                );
            }

            return;
        }

        $decoded = json_decode($value, true);

        if (! is_array($decoded)) {
            throw FormEntryAnswerCannotBeSavedException::invalidValue(
                sprintf('"%s" must be a valid grid of values.', $label),
            );
        }

        $config = self::normalizeGridConfig($optionJson);
        $rowKeys = array_column($config['rows'], 'key');
        $columnKeys = array_column($config['columns'], 'key');
        $min = $config['input']['min'];
        $max = $config['input']['max'];

        foreach ($decoded as $rowKey => $cells) {
            if (! in_array($rowKey, $rowKeys, true)) {
                throw FormEntryAnswerCannotBeSavedException::invalidValue(
                    sprintf('"%s" contains an unknown row.', $label),
                );
            }

            if (! is_array($cells)) {
                throw FormEntryAnswerCannotBeSavedException::invalidValue(
                    sprintf('"%s" contains an unknown column.', $label),
                );
            }

            foreach ($cells as $columnKey => $cellValue) {
                if (! in_array($columnKey, $columnKeys, true)) {
                    throw FormEntryAnswerCannotBeSavedException::invalidValue(
                        sprintf('"%s" contains an unknown column.', $label),
                    );
                }

                if ($cellValue === null || $cellValue === '') {
                    continue;
                }

                if (! is_numeric($cellValue)) {
                    throw FormEntryAnswerCannotBeSavedException::invalidValue(
                        sprintf('"%s" must be numeric.', $label),
                    );
                }

                $numericValue = (float) $cellValue;

                if ($numericValue < $min || $numericValue > $max) {
                    throw FormEntryAnswerCannotBeSavedException::invalidValue(
                        sprintf('"%s" must be between %d and %d.', $label, $min, $max),
                    );
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>|null  $optionJson
     */
    private static function assertScale(string $label, ?array $optionJson, string $value): void
    {
        if (! is_numeric($value)) {
            throw FormEntryAnswerCannotBeSavedException::invalidValue(
                sprintf('"%s" must be a number.', $label),
            );
        }

        $numericValue = (float) $value;
        $config = self::normalizeScaleConfig($optionJson);
        $min = $config['min'];
        $max = $config['max'];
        $step = $config['step'];

        if ($numericValue < $min || $numericValue > $max) {
            throw FormEntryAnswerCannotBeSavedException::invalidValue(
                sprintf('"%s" must be between %d and %d.', $label, $min, $max),
            );
        }

        $stepsFromMin = ($numericValue - $min) / $step;

        if (abs($stepsFromMin - round($stepsFromMin)) > 0.00001) {
            throw FormEntryAnswerCannotBeSavedException::invalidValue(
                sprintf('"%s" must use step %d.', $label, $step),
            );
        }
    }
}
