<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Templates;

use App\Core\Support\EncryptedId;
use App\Domains\Templates\Enums\TemplateFieldType;
use App\Domains\Templates\Enums\TemplateType;
use App\Domains\Templates\Support\TemplateAnswerValidator;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The template types, the active therapists and the field builder setup (the physio editor's type menu and
 * empty row) of the admin template form.
 */
final class AdminTemplateOptionsResource extends JsonResource
{
    /**
     * @param  list<array{user_id: int|string, label: string}>  $therapists  TherapistUserSelectRepository::activeTherapistsForAdminSelectOrderedByLabel()
     * @param  array<string, mixed>  $emptyField  TemplateService::emptyBuilderFieldRow()
     */
    public function __construct(array $therapists, private readonly array $emptyField)
    {
        parent::__construct($therapists);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var list<array{user_id: int|string, label: string}> $therapists */
        $therapists = $this->resource;

        return [
            'types' => array_map(static fn (TemplateType $type): array => [
                'value' => $type->value,
                'label' => $type->label(),
            ], TemplateType::cases()),
            'therapists' => array_map(static fn (array $row): array => [
                'id' => EncryptedId::encode((int) $row['user_id']),
                'label' => (string) $row['label'],
            ], $therapists),
            'field_builder' => [
                'empty_field' => $this->emptyField,
                'type_options' => collect(TemplateFieldType::creatable())
                    ->reject(static fn (TemplateFieldType $type): bool => $type === TemplateFieldType::Section)
                    ->map(static fn (TemplateFieldType $type): array => [
                        'value' => $type->value,
                        'label' => $type->builderMenuLabel(),
                    ])->values()->all(),
                'option_types' => TemplateFieldType::optionBearingValues(),
                'scale_type' => TemplateFieldType::Scale->value,
                'section_type' => TemplateFieldType::Section->value,
                'scale_min' => TemplateAnswerValidator::SCALE_VALUE_MIN,
                'scale_max' => TemplateAnswerValidator::SCALE_VALUE_MAX,
            ],
        ];
    }
}
