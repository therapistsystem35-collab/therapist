<?php

declare(strict_types=1);

namespace App\Domains\Templates\Presenters;

use App\Core\Support\EncryptedId;
use App\Domains\Templates\Enums\TemplateFieldType;
use App\Domains\Templates\Enums\TemplatePublicationStatus;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Services\TemplateService;
use App\Domains\Templates\Support\SurveyJsTemplateMapper;
use App\Domains\Templates\Support\SystemTemplateText;
use App\Domains\Templates\Support\TemplateAnswerValidator;
use App\Domains\Templates\Support\TemplateBuilderFields;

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
            ? TemplateBuilderFields::rowsFromTemplate($template)
            : [TemplateBuilderFields::emptyRow()];
        // A system template opens read-only: show it in the request's locale. Editable templates keep their stored text,
        // so a save can never write a translation back.
        $localized = $readOnly && SystemTemplateText::isSystem($template);
        if ($localized) {
            $fields = SystemTemplateText::builderRows($template, $fields);
        }
        $displayName = $localized ? SystemTemplateText::name($template) : (string) ($template->name ?? '');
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
            'newTemplate_name' => $displayName,
            'newTemplate_desc' => $localized ? SystemTemplateText::description($template) : $template?->desc,
            'newTemplate_appliesToCase' => (bool) ($template->applies_to_case ?? true),
            'newTemplate_appliesToSession' => (bool) ($template->applies_to_session ?? false),
            'newTemplate_allowsRepeat' => (bool) ($template->allows_repeat ?? true),
            'newTemplate_fields' => $fields,
            'locked_field_ids' => $template !== null ? $this->templates->answeredFieldIds($template) : [],
            'empty_field' => TemplateBuilderFields::emptyRow(),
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
            'preview' => $this->preview($fields, $displayName),
            'links' => ['library' => '/physio-dashboard/templates'],
        ];
    }

    /**
     * The SurveyJS schema a patient would fill: deactivated questions are left out, as on a real fill.
     *
     * @param  array<int, mixed>  $rows  builder rows, saved or not
     * @return array<string, mixed>
     */
    public function preview(array $rows, string $title): array
    {
        $active = array_values(array_filter(
            $rows,
            static fn (mixed $row): bool => is_array($row) && ! (bool) ($row['archived'] ?? false),
        ));

        return $this->survey->fromBuilderRows($active, $title);
    }
}
