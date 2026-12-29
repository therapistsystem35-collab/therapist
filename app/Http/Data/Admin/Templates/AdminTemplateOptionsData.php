<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Templates;

use App\Core\Support\EncryptedId;
use App\Domains\Templates\Enums\TemplateType;
use App\Http\Data\Admin\CaseBriefLimits\EligibleTherapistData;
use App\Http\Data\Shared\OptionData;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** GET /api/admin/templates/options: the pickers of the template form. */
#[MapOutputName(SnakeCaseMapper::class)]
final class AdminTemplateOptionsData extends Data
{
    /**
     * @param  list<OptionData>  $types
     * @param  list<EligibleTherapistData>  $therapists
     */
    public function __construct(
        public array $types,
        public array $therapists,
        public TemplateFieldBuilderData $fieldBuilder,
    ) {}

    /**
     * @param  list<array{user_id: int, label: string}>  $therapists
     * @param  array<string, mixed>  $emptyField
     */
    public static function forTherapists(array $therapists, array $emptyField): self
    {
        return new self(
            types: array_map(static fn (TemplateType $type): OptionData => new OptionData($type->value, $type->label()), TemplateType::cases()),
            therapists: array_map(static fn (array $row): EligibleTherapistData => new EligibleTherapistData(EncryptedId::encode((int) $row['user_id']), (string) $row['label']), $therapists),
            fieldBuilder: TemplateFieldBuilderData::forEmptyField($emptyField),
        );
    }
}
