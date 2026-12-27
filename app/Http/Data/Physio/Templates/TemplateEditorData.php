<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Templates;

use App\Http\Data\Shared\OptionData;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * GET /api/physio/templates/{template}/edit (and /templates/new): the editor (TemplateEditorPresenter::draft).
 * The form fields keep their 422 keys (`newTemplate_*`); builder rows and the SurveyJS preview are passed through.
 */
#[MapOutputName(SnakeCaseMapper::class)]
final class TemplateEditorData extends Data
{
    /**
     * @param  list<array<string, mixed>>  $fields  builder rows
     * @param  list<int>  $lockedFieldIds  fields with answers: their type cannot change
     * @param  array<string, mixed>  $emptyField  a new builder row
     * @param  list<OptionData>  $typeOptions
     * @param  list<string>  $optionTypes
     * @param  array<string, mixed>  $preview  SurveyJS schema of the last saved version
     */
    public function __construct(
        public ?string $id,
        public bool $readOnly,
        public bool $canSaveDraft,
        /** draft or published */
        public string $status,
        public string $statusLabel,
        #[MapOutputName('newTemplate_name')]
        public string $name,
        #[MapOutputName('newTemplate_desc')]
        public ?string $desc,
        #[MapOutputName('newTemplate_appliesToCase')]
        public bool $appliesToCase,
        #[MapOutputName('newTemplate_appliesToSession')]
        public bool $appliesToSession,
        #[MapOutputName('newTemplate_allowsRepeat')]
        public bool $allowsRepeat,
        #[MapOutputName('newTemplate_fields')]
        public array $fields,
        public array $lockedFieldIds,
        public array $emptyField,
        public array $typeOptions,
        public array $optionTypes,
        public string $scaleType,
        /** The section header type: a title and description between questions, never answered. */
        public string $sectionType,
        /** The widest range a linear scale may span. */
        public int $scaleMin,
        public int $scaleMax,
        public array $preview,
        public TemplateEditorLinksData $links,
    ) {}

    /** @param  array<string, mixed>  $draft  TemplateEditorPresenter::draft() */
    public static function forDraft(array $draft): self
    {
        return new self(
            id: $draft['id'],
            readOnly: (bool) $draft['read_only'],
            canSaveDraft: (bool) $draft['can_save_draft'],
            status: (string) $draft['status'],
            statusLabel: (string) $draft['status_label'],
            name: (string) $draft['newTemplate_name'],
            desc: $draft['newTemplate_desc'],
            appliesToCase: (bool) $draft['newTemplate_appliesToCase'],
            appliesToSession: (bool) $draft['newTemplate_appliesToSession'],
            allowsRepeat: (bool) $draft['newTemplate_allowsRepeat'],
            fields: array_values($draft['newTemplate_fields']),
            lockedFieldIds: array_values($draft['locked_field_ids']),
            emptyField: $draft['empty_field'],
            typeOptions: array_map(static fn (array $option): OptionData => new OptionData((string) $option['value'], (string) $option['label']), $draft['type_options']),
            optionTypes: array_values($draft['option_types']),
            scaleType: (string) $draft['scale_type'],
            sectionType: (string) $draft['section_type'],
            scaleMin: (int) $draft['scale_min'],
            scaleMax: (int) $draft['scale_max'],
            preview: $draft['preview'],
            links: new TemplateEditorLinksData((string) $draft['links']['library']),
        );
    }
}
