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

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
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
