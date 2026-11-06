<?php

declare(strict_types=1);

namespace App\Domains\Templates\Presenters;

use App\Core\Support\EncryptedId;
use App\Domains\Templates\Enums\TemplateFieldType;
use App\Domains\Templates\Enums\TemplatePublicationStatus;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Services\TemplateService;
use App\Domains\Templates\Support\SurveyJsTemplateMapper;
use App\Domains\Templates\Support\TemplateAnswerValidator;

/**
 * The physio template editor (F20): the builder rows of a template (or one empty row for a new one),
 * what the therapist may change, the field type menu and the SurveyJS preview. Field names stay
 * newTemplate_* so a 422 matches the editor.
 */
final class TemplateEditorPresenter
{
    public function __construct(
        private readonly TemplateService $templates,
        private readonly SurveyJsTemplateMapper $survey,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function draft(?Template $template, int $therapistId): array
    {
        $readOnly = $template !== null && ! $this->templates->canEditCustomTemplateMetadata($template, $therapistId);
        $fields = $template !== null
            ? $this->templates->builderFieldRowsFromTemplate($template)
            : [$this->templates->emptyBuilderFieldRow()];
        $status = $template?->status instanceof TemplatePublicationStatus
            ? $template->status->value
            : TemplatePublicationStatus::Draft->value;
        $canSaveDraft = ! $readOnly && (
            $template === null
            || $status !== TemplatePublicationStatus::Published->value
            || ! $this->templates->hasAnsweredData($template)
        );

        return [
            'id' => $template !== null ? EncryptedId::encode((int) $template->id) : null,
            'read_only' => $readOnly,
            'can_save_draft' => $canSaveDraft,
            'status' => $status,
            'status_label' => TemplatePublicationStatus::tryFrom($status)?->label() ?? 'Draft',
            'newTemplate_name' => (string) ($template->name ?? ''),
            'newTemplate_desc' => $template?->desc,
            'newTemplate_appliesToCase' => (bool) ($template->applies_to_case ?? true),
            'newTemplate_appliesToSession' => (bool) ($template->applies_to_session ?? false),
            'newTemplate_allowsRepeat' => (bool) ($template->allows_repeat ?? true),
            'newTemplate_fields' => $fields,
            'locked_field_ids' => $template !== null ? $this->templates->answeredFieldIds($template) : [],
            'empty_field' => $this->templates->emptyBuilderFieldRow(),
            'type_options' => collect(TemplateFieldType::creatable())
                ->reject(static fn (TemplateFieldType $type): bool => $type === TemplateFieldType::Section)
                ->map(static fn (TemplateFieldType $type): array => [
                    'value' => $type->value,
                    'label' => $type->builderMenuLabel(),
                ])->values()->all(),
            'option_types' => TemplateFieldType::optionBearingValues(),
            'scale_type' => TemplateFieldType::Scale->value,
            'scale_min' => TemplateAnswerValidator::SCALE_VALUE_MIN,
            'scale_max' => TemplateAnswerValidator::SCALE_VALUE_MAX,
            'preview' => $this->survey->fromBuilderRows($fields, (string) ($template->name ?? '')),
            'links' => ['library' => '/physio-dashboard/templates'],
        ];
    }

    /** The toast after a save, from the publication before and after it. */
    public function savedMessage(TemplatePublicationStatus $status, string $previous): string
    {
        return match (true) {
            $status === TemplatePublicationStatus::Published && $previous === TemplatePublicationStatus::Published->value => 'Changes saved.',
            $status === TemplatePublicationStatus::Published => 'Template published.',
            $previous === TemplatePublicationStatus::Published->value => 'Template returned to draft.',
            default => 'Draft saved.',
        };
    }
}
