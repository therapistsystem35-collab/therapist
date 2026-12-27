<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Templates;

use App\Core\Support\EncryptedId;
use App\Domains\Templates\Enums\TemplatePublicationStatus;
use App\Domains\Templates\Enums\TemplateType;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Support\SystemTemplateText;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** One template card on the physio templates page. */
#[MapOutputName(SnakeCaseMapper::class)]
final class PhysioTemplateCardData extends Data
{
    public function __construct(
        public string $id,
        public string $name,
        public string $description,
        public bool $isSystem,
        public bool $isActive,
        /** A TemplatePublicationStatus value; null on a system template. */
        public ?string $publication,
        public ?string $publicationLabel,
        /** chart-bar (a session template) or document-text */
        public string $icon,
        /** Activate, Deactivate or Delete */
        public string $action,
        public bool $canEdit,
    ) {}

    /**
     * @param  array{isActive: bool, canHardDelete: bool}  $flags  TemplateService::templateRowFlags row
     */
    public static function forTemplate(Template $template, array $flags, bool $canEdit): self
    {
        $isSystem = $template->type === TemplateType::System || (bool) $template->is_default;
        $active = (bool) $flags['isActive'];
        $canDelete = (bool) $flags['canHardDelete'];
        $publication = $template->status;

        return new self(
            id: EncryptedId::encode((int) $template->id),
            name: SystemTemplateText::name($template),
            description: SystemTemplateText::description($template),
            isSystem: $isSystem,
            isActive: $active,
            publication: $isSystem ? null : $publication->value,
            publicationLabel: $isSystem ? null : $publication->label(),
            icon: (bool) $template->applies_to_session && ! (bool) $template->applies_to_case ? 'chart-bar' : 'document-text',
            action: ! $active
                ? 'Activate'
                : ($template->type === TemplateType::System ? 'Deactivate' : ($canDelete ? 'Delete' : 'Deactivate')),
            canEdit: $canEdit,
        );
    }
}
