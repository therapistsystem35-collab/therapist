<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Templates;

use App\Domains\Templates\Enums\TemplateFieldType;
use App\Domains\Templates\Support\TemplateAnswerValidator;
use App\Http\Data\Shared\OptionData;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** What the field builder needs: an empty row, the creatable types and the scale range. */
#[MapOutputName(SnakeCaseMapper::class)]
final class TemplateFieldBuilderData extends Data
{
    /**
     * @param  array<string, mixed>  $emptyField  a new builder row
     * @param  list<OptionData>  $typeOptions
     * @param  list<string>  $optionTypes
     */
    public function __construct(
        public array $emptyField,
        public array $typeOptions,
        public array $optionTypes,
        public string $scaleType,
        public string $sectionType,
        public int $scaleMin,
        public int $scaleMax,
    ) {}

    /** @param  array<string, mixed>  $emptyField */
    public static function forEmptyField(array $emptyField): self
    {
        return new self(
            emptyField: $emptyField,
            typeOptions: collect(TemplateFieldType::creatable())
                ->reject(static fn (TemplateFieldType $type): bool => $type === TemplateFieldType::Section)
                ->map(static fn (TemplateFieldType $type): OptionData => new OptionData($type->value, $type->builderMenuLabel()))
                ->values()->all(),
            optionTypes: TemplateFieldType::optionBearingValues(),
            scaleType: TemplateFieldType::Scale->value,
            sectionType: TemplateFieldType::Section->value,
            scaleMin: TemplateAnswerValidator::SCALE_VALUE_MIN,
            scaleMax: TemplateAnswerValidator::SCALE_VALUE_MAX,
        );
    }
}
