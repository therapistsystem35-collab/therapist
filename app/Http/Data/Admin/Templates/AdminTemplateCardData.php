<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Templates;

use App\Core\Support\EncryptedId;
use App\Domains\Templates\Models\Template;
use Illuminate\Support\Str;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** One template in the admin template library. */
#[MapOutputName(SnakeCaseMapper::class)]
final class AdminTemplateCardData extends Data
{
    public function __construct(
        public string $id,
        public string $name,
        public string $desc,
        public bool $isDefault,
        public string $type,
        public string $typeLabel,
        /** "Case", "Session", "Case, Session" or "None" */
        public string $appliesTo,
        public int $fieldsCount,
        public string $ownerLabel,
        public AdminTemplateEditData $edit,
    ) {}

    public static function forTemplate(Template $template): self
    {
        $owner = $template->user;
        $isAdminOwner = $owner?->isAdmin() ?? (bool) $template->is_default;
        $type = $template->type;
        $applies = collect([
            $template->applies_to_case ? 'Case' : null,
            $template->applies_to_session ? 'Session' : null,
        ])->filter()->implode(', ');
        $ownerName = $owner?->fullName() ?? '';

        return new self(
            id: EncryptedId::encode((int) $template->id),
            name: (string) $template->name,
            desc: Str::limit((string) ($template->desc ?? ''), 160),
            isDefault: (bool) $template->is_default,
            type: $type->value,
            typeLabel: $type->label(),
            appliesTo: $applies !== '' ? $applies : 'None',
            fieldsCount: (int) ($template->getAttribute('fields_count') ?? 0),
            ownerLabel: $owner === null ? 'Unassigned' : ($owner->isAdmin() ? $ownerName.' (Admin)' : $ownerName),
            edit: new AdminTemplateEditData(
                ownerType: $isAdminOwner ? 'admin' : 'therapist',
                therapistId: $isAdminOwner || $owner === null ? '' : EncryptedId::encode((int) $owner->id),
                name: (string) $template->name,
                desc: (string) ($template->desc ?? ''),
                type: $type->value,
                appliesToCase: (bool) $template->applies_to_case,
                appliesToSession: (bool) $template->applies_to_session,
            ),
        );
    }
}
