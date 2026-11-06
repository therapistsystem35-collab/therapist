<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Templates;

use App\Core\Support\EncryptedId;
use App\Domains\Templates\Enums\TemplateType;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The template types and the active therapists of the admin template form.
 */
final class AdminTemplateOptionsResource extends JsonResource
{
    /**
     * @param  list<array{user_id: int|string, label: string}>  $therapists  TherapistUserSelectRepository::activeTherapistsForAdminSelectOrderedByLabel()
     */
    public function __construct(array $therapists)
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
        ];
    }
}
