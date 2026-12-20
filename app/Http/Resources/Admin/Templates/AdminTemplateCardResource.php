<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Templates;

use App\Core\Support\EncryptedId;
use App\Domains\Templates\Enums\TemplateType;
use App\Domains\Templates\Models\Template;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/**
 * A card of the admin template library, with the values of its edit form.
 *
 * @mixin Template
 */
final class AdminTemplateCardResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Template $template */
        $template = $this->resource;
        $owner = $template->user;
        $isAdminOwner = $owner?->isAdmin() ?? (bool) $template->is_default;
        $type = $template->type instanceof TemplateType
            ? $template->type
            : TemplateType::tryFrom((string) $template->type);
        $applies = collect([
            $template->applies_to_case ? 'Case' : null,
            $template->applies_to_session ? 'Session' : null,
        ])->filter()->implode(', ');
        $ownerName = $owner?->fullName() ?? '';

        return [
            'id' => EncryptedId::encode((int) $template->id),
            'name' => (string) $template->name,
            'desc' => Str::limit((string) ($template->desc ?? ''), 160),
            'is_default' => (bool) $template->is_default,
            'type' => $type?->value ?? (string) $template->type,
            'type_label' => $type?->label() ?? ucfirst((string) $template->type),
            'applies_to' => $applies !== '' ? $applies : 'None',
            'fields_count' => (int) ($template->fields_count ?? 0),
            'owner_label' => $owner === null
                ? 'Unassigned'
                : ($owner->isAdmin() ? $ownerName.' (Admin)' : $ownerName),
            'edit' => [
                'owner_type' => $isAdminOwner ? 'admin' : 'therapist',
                'therapist_id' => $isAdminOwner || $owner === null ? '' : EncryptedId::encode((int) $owner->id),
                'name' => (string) $template->name,
                'desc' => (string) ($template->desc ?? ''),
                'type' => $type?->value ?? (string) $template->type,
                'applies_to_case' => (bool) $template->applies_to_case,
                'applies_to_session' => (bool) $template->applies_to_session,
            ],
        ];
    }
}
