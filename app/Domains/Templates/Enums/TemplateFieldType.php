<?php

declare(strict_types=1);

namespace App\Domains\Templates\Enums;

enum TemplateFieldType: string
{
    case Text = 'text';
    case Number = 'number';
    case Textarea = 'textarea';
    case Select = 'select';
    case Boolean = 'boolean';
    case Date = 'date';
    case Multiselect = 'multiselect';
    case Scale = 'scale';
    case Section = 'section';
    case Grid = 'grid';

    public function label(): string
    {
        return match ($this) {
            self::Text => 'Text',
            self::Number => 'Number',
            self::Textarea => 'Textarea',
            self::Select => 'Select',
            self::Boolean => 'Yes / No',
            self::Date => 'Date',
            self::Multiselect => 'Multi-select',
            self::Scale => 'Scale',
            self::Section => 'Section header',
            self::Grid => 'Grid',
        };
    }

    /**
     * Friendlier labels for the Forms-style builder type menu (storage values unchanged).
     */
    public function builderMenuLabel(): string
    {
        return match ($this) {
            self::Text => 'Short answer',
            self::Number => 'Number',
            self::Textarea => 'Paragraph',
            self::Select => 'Dropdown',
            self::Boolean => 'Yes / No',
            self::Date => 'Date',
            self::Multiselect => 'Checkboxes',
            self::Scale => 'Linear scale',
            self::Section => 'Section',
            self::Grid => 'Grid',
        };
    }

    public function isAnswerable(): bool
    {
        return $this !== self::Section;
    }

    public function bearsOptions(): bool
    {
        return $this === self::Select || $this === self::Multiselect;
    }

    public function bearsScaleConfig(): bool
    {
        return $this === self::Scale;
    }

    public function bearsGridConfig(): bool
    {
        return $this === self::Grid;
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Field types selectable through the generic template builder UI (admin
     * create + physio builder). Grid is code/seed-defined only and must
     * never appear here.
     *
     * @return list<self>
     */
    public static function creatable(): array
    {
        return array_values(array_filter(
            self::cases(),
            static fn (self $case): bool => $case !== self::Grid,
        ));
    }

    /**
     * @return list<string>
     */
    public static function answerableValues(): array
    {
        return array_values(array_filter(
            self::values(),
            static fn (string $value): bool => TemplateFieldType::from($value)->isAnswerable(),
        ));
    }

    /**
     * @return list<string>
     */
    public static function optionBearingValues(): array
    {
        return array_values(array_filter(
            self::values(),
            static fn (string $value): bool => TemplateFieldType::from($value)->bearsOptions(),
        ));
    }

    public static function validationInRule(): string
    {
        return 'in:'.implode(',', self::values());
    }
}
