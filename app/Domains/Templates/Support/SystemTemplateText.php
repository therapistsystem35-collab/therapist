<?php

declare(strict_types=1);

namespace App\Domains\Templates\Support;

use App\Domains\Templates\Enums\TemplateType;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;

/**
 * Display text of the seeded system templates in the request's locale. Stored names, field labels, grid row and column
 * keys stay English and unchanged; this only swaps what is shown, from `physio.system_templates` (lang-parts
 * templates.php). A template is looked up by its slugged English name, a field by its `field_key`, a grid row or column
 * by its key, a suffix by its symbol. Anything without a key, and every therapist's own template, is shown as stored.
 */
final class SystemTemplateText
{
    private const BASE = 'physio.system_templates';

    /** Stored grid suffixes and their lang keys. */
    private const SUFFIXES = ['°' => 'degrees', '/5' => 'out_of_5'];

    public static function isSystem(?Template $template): bool
    {
        return $template !== null && $template->type === TemplateType::System;
    }

    public static function name(?Template $template, string $fallback = ''): string
    {
        $stored = $template !== null ? (string) $template->name : $fallback;

        if (! self::isSystem($template)) {
            return $stored !== '' ? $stored : $fallback;
        }

        return self::line(self::templateKey($template).'.name', $stored);
    }

    public static function description(Template $template): string
    {
        $stored = (string) ($template->desc ?? '');

        return self::isSystem($template) ? self::line(self::templateKey($template).'.description', $stored) : $stored;
    }

    public static function fieldLabel(TemplateField $field): string
    {
        $template = $field->template;

        if (! self::isSystem($template)) {
            return (string) $field->label;
        }

        return self::line(self::templateKey($template).'.fields.'.$field->field_key, (string) $field->label);
    }

    /**
     * The field's option_json with grid row and column labels and the suffix in the current locale; other option
     * shapes are returned as stored.
     *
     * @param  array<string, mixed>|null  $optionJson
     * @return array<string, mixed>|null
     */
    public static function optionJson(?Template $template, ?array $optionJson): ?array
    {
        if (! self::isSystem($template) || $optionJson === null) {
            return $optionJson;
        }

        foreach (['rows', 'columns'] as $part) {
            if (! isset($optionJson[$part]) || ! is_array($optionJson[$part])) {
                continue;
            }

            $optionJson[$part] = array_map(static function ($item) use ($part) {
                if (! is_array($item) || ! isset($item['key'])) {
                    return $item;
                }

                $item['label'] = self::line(self::BASE.'.grid.'.$part.'.'.$item['key'], (string) ($item['label'] ?? $item['key']));

                return $item;
            }, $optionJson[$part]);
        }

        $suffix = $optionJson['input']['suffix'] ?? null;

        if (is_string($suffix) && isset(self::SUFFIXES[$suffix])) {
            $optionJson['input']['suffix'] = self::line(self::BASE.'.grid.suffixes.'.self::SUFFIXES[$suffix], $suffix);
        }

        return $optionJson;
    }

    /**
     * A copy of the field with its label and options in the current locale (the model itself is left as loaded).
     */
    public static function field(TemplateField $field): TemplateField
    {
        if (! self::isSystem($field->template)) {
            return $field;
        }

        $copy = clone $field;
        $copy->label = self::fieldLabel($field);
        $copy->option_json = self::optionJson($field->template, is_array($field->option_json) ? $field->option_json : null);

        return $copy;
    }

    /**
     * Draft field arrays (FormEntryService::draftFieldArrays, keyed by field id) with label and options translated.
     *
     * @param  list<array<string, mixed>>  $fields
     * @return list<array<string, mixed>>
     */
    public static function draftFields(?Template $template, array $fields): array
    {
        if (! self::isSystem($template)) {
            return $fields;
        }

        $byId = $template->fields->keyBy('id');

        return array_map(static function (array $row) use ($template, $byId): array {
            $model = $byId->get((int) ($row['id'] ?? 0));

            if ($model !== null) {
                $row['label'] = self::line(self::templateKey($template).'.fields.'.$model->field_key, (string) ($row['label'] ?? ''));
            }

            $row['option_json'] = self::optionJson($template, is_array($row['option_json'] ?? null) ? $row['option_json'] : null);

            return $row;
        }, $fields);
    }

    /**
     * Template builder rows (TemplateBuilderFields::rowFromModel) of a system template, for its read-only preview.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public static function builderRows(?Template $template, array $rows): array
    {
        if (! self::isSystem($template)) {
            return $rows;
        }

        $byId = $template->fields->keyBy('id');

        return array_map(static function (array $row) use ($template, $byId): array {
            $model = $byId->get((int) ($row['id'] ?? 0));

            if ($model !== null) {
                $row['label'] = self::line(self::templateKey($template).'.fields.'.$model->field_key, (string) ($row['label'] ?? ''));
            }

            if (isset($row['grid_rows']) || isset($row['grid_columns'])) {
                $grid = self::optionJson($template, [
                    'rows' => $row['grid_rows'] ?? [],
                    'columns' => $row['grid_columns'] ?? [],
                    'input' => $row['grid_input'] ?? [],
                ]) ?? [];
                $row['grid_rows'] = $grid['rows'] ?? [];
                $row['grid_columns'] = $grid['columns'] ?? [];
                $row['grid_input'] = $grid['input'] ?? [];
            }

            return $row;
        }, $rows);
    }

    private static function templateKey(Template $template): string
    {
        return self::BASE.'.templates.'.Str::slug((string) $template->name, '_');
    }

    private static function line(string $key, string $fallback): string
    {
        return Lang::has($key) ? (string) __($key) : $fallback;
    }
}
