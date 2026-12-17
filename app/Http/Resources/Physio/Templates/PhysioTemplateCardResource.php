<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Templates;

use App\Core\Support\EncryptedId;
use App\Domains\Templates\Enums\TemplatePublicationStatus;
use App\Domains\Templates\Enums\TemplateType;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Support\SystemTemplateText;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One card of the physio template library: system or custom, active for this therapist, the
 * publication of a custom one, and the one menu action (Activate, Deactivate or Delete).
 *
 * @mixin Template
 */
final class PhysioTemplateCardResource extends JsonResource
{
    /**
     * @param  array{isActive: bool, canHardDelete: bool}  $flags  TemplateService::templateRowFlags row
     */
    public function __construct(Template $template, private readonly array $flags, private readonly bool $canEdit)
    {
        parent::__construct($template);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Template $template */
        $template = $this->resource;
        $isSystem = $template->type === TemplateType::System || (bool) $template->is_default;
        $active = (bool) $this->flags['isActive'];
        $canDelete = (bool) $this->flags['canHardDelete'];
        $publication = $template->status instanceof TemplatePublicationStatus
            ? $template->status
            : TemplatePublicationStatus::Published;
        $action = ! $active
            ? 'Activate'
            : ($template->type === TemplateType::System ? 'Deactivate' : ($canDelete ? 'Delete' : 'Deactivate'));

        return [
            'id' => EncryptedId::encode((int) $template->id),
            'name' => SystemTemplateText::name($template),
            'description' => SystemTemplateText::description($template),
            'is_system' => $isSystem,
            'is_active' => $active,
            'publication' => $isSystem ? null : $publication->value,
            'publication_label' => $isSystem ? null : $publication->label(),
            'icon' => (bool) $template->applies_to_session && ! (bool) $template->applies_to_case
                ? 'chart-bar'
                : 'document-text',
            'action' => $action,
            'can_edit' => $this->canEdit,
        ];
    }
}
