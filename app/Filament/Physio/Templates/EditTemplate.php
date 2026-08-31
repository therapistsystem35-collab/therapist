<?php

declare(strict_types=1);

namespace App\Filament\Physio\Templates;

use App\Core\Support\EncryptedId;
use App\Core\Support\Traits\DecryptsRouteIds;
use App\Domains\Templates\Actions\CreateCustomTemplateAction;
use App\Domains\Templates\Actions\UpdateCustomTemplateAction;
use App\Domains\Templates\DTO\CreateCustomTemplateData;
use App\Domains\Templates\DTO\UpdateCustomTemplateData;
use App\Domains\Templates\Enums\TemplateFieldType;
use App\Domains\Templates\Exceptions\FormEntryAnswerCannotBeSavedException;
use App\Domains\Templates\Interface\Services\IFormEntryService;
use App\Domains\Templates\Interface\Services\ITemplateService;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Support\SurveyJsTemplateMapper;
use App\Domains\Templates\Support\TemplateAnswerValidator;
use App\Filament\Concerns\NotifiesWithFilament;
use App\Filament\Physio\Pages\TemplatesList;
use App\Filament\Physio\Templates\TemplateDetails;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Throwable;

class EditTemplate extends Page
{
    use DecryptsRouteIds;
    use NotifiesWithFilament;

    private const DRAFT_SESSION_KEY = 'physio.templates.builder_draft';

    protected static ?string $navigationLabel = null;

    protected static ?string $slug = 'templates/create';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.physio.templates.edit-template';

    #[Locked]
    public ?int $templateId = null;

    public string $newTemplate_name = '';

    public bool $newTemplate_appliesToCase = true;

    public bool $newTemplate_appliesToSession = false;

    public ?string $newTemplate_desc = null;

    /** @var array<int, array{id: int|null, label: string, type: string, required: bool, options: array<int, string>, scale_min: int, scale_max: int, scale_step: int}> */
    public array $newTemplate_fields = [];

    /** @var array<string, mixed> */
    public array $previewSurveyJson = [];

    /** @var list<array<string, mixed>> */
    #[Locked]
    public array $previewNormalizedFields = [];

    /** @var array<string, string> */
    public array $previewFillErrors = [];

    #[Locked]
    public ?int $pendingRemoveFieldIndex = null;

    public bool $showRemoveFieldModal = false;

    /** @var list<int>|null */
    private ?array $lockedFieldIdsCache = null;

    protected CreateCustomTemplateAction $createAction;

    protected UpdateCustomTemplateAction $updateAction;

    protected ITemplateService $templateService;

    protected IFormEntryService $formEntryService;

    public function boot(
        CreateCustomTemplateAction $createAction,
        UpdateCustomTemplateAction $updateAction,
        ITemplateService $templateService,
        IFormEntryService $formEntryService,
    ): void {
        $this->createAction = $createAction;
        $this->updateAction = $updateAction;
        $this->templateService = $templateService;
        $this->formEntryService = $formEntryService;
    }

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $templateId = $this->decryptOptionalTemplateId();

        if ($templateId !== null && $templateId > 0) {
            $template = $this->templateService->findVisibleToTherapist($templateId, (int) auth()->id());

            abort_unless(
                $template !== null && $this->templateService->canEditCustomTemplateMetadata($template, (int) auth()->id()),
                403,
            );

            $this->fillFromTemplate($template);
        }

        if (request()->boolean('draft')) {
            $this->restoreDraftFromSession();
        }
    }

    public function updated(string $propertyName): void
    {
        if (
            $propertyName !== 'newTemplate_name'
            && $propertyName !== 'newTemplate_desc'
            && $propertyName !== 'newTemplate_appliesToCase'
            && $propertyName !== 'newTemplate_appliesToSession'
        ) {
            return;
        }

        $this->validateOnly($propertyName);
    }

    /**
     * @return array<string, mixed>
     */
    public function designerSurveySchema(): array
    {
        return (new SurveyJsTemplateMapper)->forDesigner($this->newTemplate_fields);
    }

    /**
     * @return list<int>
     */
    public function designerLockedFieldIds(): array
    {
        return $this->lockedFieldIds();
    }

    /**
     * @param  array<string, mixed>  $surveyJson
     */
    public function saveFromSurvey(array $surveyJson)
    {
        $this->newTemplate_fields = (new SurveyJsTemplateMapper)->toBuilderRows($surveyJson);

        return $this->saveTemplate();
    }

    /**
     * @param  array<string, mixed>  $surveyJson
     */
    public function previewFromSurvey(array $surveyJson): void
    {
        $this->newTemplate_fields = (new SurveyJsTemplateMapper)->toBuilderRows($surveyJson);
        $this->previewTemplate();
    }

    public function updatedNewTemplateFields(mixed $value, ?string $key = null): void
    {
        if ($key === null || ! str_ends_with($key, '.type')) {
            return;
        }

        $index = (int) explode('.', $key)[0];

        if (($this->newTemplate_fields[$index]['type'] ?? '') === TemplateFieldType::Section->value) {
            $this->newTemplate_fields[$index]['required'] = false;
        }

        if (
            in_array($this->newTemplate_fields[$index]['type'] ?? '', TemplateFieldType::optionBearingValues(), true)
            && ($this->newTemplate_fields[$index]['options'] ?? []) === []
        ) {
            $this->newTemplate_fields[$index]['options'] = [''];
        }
    }

    public function addField(): void
    {
        $this->newTemplate_fields[] = $this->emptyFieldRow();
    }

    public function addFieldAfter(int $afterIndex): void
    {
        if (! isset($this->newTemplate_fields[$afterIndex])) {
            return;
        }

        array_splice($this->newTemplate_fields, $afterIndex + 1, 0, [$this->emptyFieldRow()]);
        $this->newTemplate_fields = array_values($this->newTemplate_fields);
    }

    public function removeField(int $index): void
    {
        if (! isset($this->newTemplate_fields[$index])) {
            return;
        }

        unset($this->newTemplate_fields[$index]);
        $this->newTemplate_fields = array_values($this->newTemplate_fields);
    }

    public function confirmRemoveField(int $index): void
    {
        if (! isset($this->newTemplate_fields[$index])) {
            return;
        }

        $this->pendingRemoveFieldIndex = $index;
        $this->showRemoveFieldModal = true;
    }

    public function closeRemoveFieldModal(): void
    {
        $this->pendingRemoveFieldIndex = null;
        $this->showRemoveFieldModal = false;
    }

    public function performRemoveField(): void
    {
        if ($this->pendingRemoveFieldIndex === null) {
            return;
        }

        $this->removeField($this->pendingRemoveFieldIndex);
        $this->closeRemoveFieldModal();
    }

    public function pendingRemoveFieldLabel(): string
    {
        if ($this->pendingRemoveFieldIndex === null) {
            return 'this question';
        }

        $label = trim((string) ($this->newTemplate_fields[$this->pendingRemoveFieldIndex]['label'] ?? ''));

        return $label !== '' ? $label : 'Untitled question';
    }

    public function pendingRemoveFieldIsLocked(): bool
    {
        if ($this->pendingRemoveFieldIndex === null) {
            return false;
        }

        return $this->fieldContentIsLocked($this->newTemplate_fields[$this->pendingRemoveFieldIndex] ?? []);
    }

    public function reorderField(int $fromIndex, int $toIndex): void
    {
        if ($fromIndex === $toIndex) {
            return;
        }

        if (! isset($this->newTemplate_fields[$fromIndex]) || ! isset($this->newTemplate_fields[$toIndex])) {
            return;
        }

        $fields = $this->newTemplate_fields;
        $moved = array_splice($fields, $fromIndex, 1);
        array_splice($fields, $toIndex, 0, $moved);

        $this->newTemplate_fields = $fields;
    }

    public function addFieldOption(int $fieldIndex): void
    {
        if (! isset($this->newTemplate_fields[$fieldIndex])) {
            return;
        }

        $this->newTemplate_fields[$fieldIndex]['options'][] = '';
    }

    public function removeFieldOption(int $fieldIndex, int $optionIndex): void
    {
        if (! isset($this->newTemplate_fields[$fieldIndex]['options'][$optionIndex])) {
            return;
        }

        unset($this->newTemplate_fields[$fieldIndex]['options'][$optionIndex]);
        $this->newTemplate_fields[$fieldIndex]['options'] = array_values(
            $this->newTemplate_fields[$fieldIndex]['options'],
        );
    }

    public function previewTemplate(): void
    {
        try {
            $fields = $this->templateService->normalizeCustomTemplateFields($this->newTemplate_fields);
        } catch (ValidationException $exception) {
            $this->notifyValidationFailure($exception);
            $this->resetPreviewFill();

            throw $exception;
        }

        $this->previewNormalizedFields = $fields;
        $this->previewFillErrors = [];
        $this->previewSurveyJson = (new SurveyJsTemplateMapper)->fromDraftFields(
            $fields,
            trim($this->newTemplate_name),
        );

        $this->dispatch('open-template-survey-preview', schema: $this->previewSurveyJson);
    }

    /**
     * @param  array<string, mixed>  $surveyData
     */
    public function completePreviewFill(array $surveyData): void
    {
        if ($this->previewNormalizedFields === []) {
            return;
        }

        $mapper = new SurveyJsTemplateMapper;
        $answers = $mapper->toAnswerStrings($this->previewNormalizedFields, $surveyData);
        $errors = [];

        foreach ($this->previewNormalizedFields as $index => $field) {
            $type = TemplateFieldType::tryFrom((string) ($field['type'] ?? ''));

            if ($type === null || ! $type->isAnswerable()) {
                continue;
            }

            try {
                TemplateAnswerValidator::assert(
                    $type,
                    (bool) ($field['required'] ?? false),
                    (string) ($field['label'] ?? ''),
                    is_array($field['option_json'] ?? null) ? $field['option_json'] : null,
                    $answers[$index] ?? '',
                );
            } catch (FormEntryAnswerCannotBeSavedException $exception) {
                $errors[$mapper->fieldName($index)] = $exception->getMessage();
            }
        }

        if ($errors !== []) {
            $this->previewFillErrors = $errors;
            $this->dispatch('template-survey-preview-errors', errors: $errors);

            return;
        }

        $this->previewFillErrors = [];
        $this->notifySuccess('Preview looks valid.');
        $this->resetPreviewFill();
        $this->dispatch('close-template-survey-preview');
    }

    public function resetPreviewFill(): void
    {
        $this->previewSurveyJson = [];
        $this->previewNormalizedFields = [];
        $this->previewFillErrors = [];
    }

    public function saveTemplate(): void
    {
        try {
            $this->validate($this->rules(), $this->messages());
            $fields = $this->templateService->normalizeCustomTemplateFields($this->newTemplate_fields);
        } catch (ValidationException $exception) {
            $this->notifyValidationFailure($exception);

            throw $exception;
        }

        $wasCreate = $this->templateId === null;

        try {
            if ($wasCreate) {
                $template = $this->createAction->execute(new CreateCustomTemplateData(
                    therapistId: (int) auth()->id(),
                    name: trim($this->newTemplate_name),
                    description: $this->normalizedDescription(),
                    appliesToCase: $this->newTemplate_appliesToCase,
                    appliesToSession: $this->newTemplate_appliesToSession,
                    fields: $fields,
                ));

                $message = 'Template created.';
            } else {
                $template = $this->updateAction->execute(new UpdateCustomTemplateData(
                    templateId: $this->templateId,
                    therapistId: (int) auth()->id(),
                    name: trim($this->newTemplate_name),
                    description: $this->normalizedDescription(),
                    appliesToCase: $this->newTemplate_appliesToCase,
                    appliesToSession: $this->newTemplate_appliesToSession,
                    fields: $fields,
                ));

                $message = 'Template updated.';
            }
        } catch (Throwable $throwable) {
            $this->notifyError('Template could not be saved.');

            throw $throwable;
        }

        session()->forget(self::DRAFT_SESSION_KEY);
        $this->lockedFieldIdsCache = null;
        $this->fillFromTemplate($template);
        $this->notifySuccess($message);

        $this->dispatch('template-survey-designer-reset', [
            'schema' => $this->designerSurveySchema(),
            'lockedIds' => $this->designerLockedFieldIds(),
        ]);

        if ($wasCreate) {
            $editUrl = static::getUrl([
                'template_id' => EncryptedId::encode((int) $template->id),
            ], panel: 'physio');

            // Keep scroll/position; only update the URL so refresh stays on this template.
            $this->js('window.history.replaceState({}, "", '.json_encode($editUrl).')');
        }
    }

    public function getTitle(): string
    {
        return $this->isEditing() ? 'Edit template' : 'Create template';
    }

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return null;
    }

    /**
     * @return array<string, string|null>
     */
    public function getBreadcrumbs(): array
    {
        return [];
    }

    /**
     * @return list<array{label: string, url: string|null}>
     */
    public function getPageBreadcrumbItems(): array
    {
        return [
            [
                'label' => 'Templates',
                'url' => TemplatesList::getUrl(panel: 'physio'),
            ],
            [
                'label' => $this->getTitle(),
                'url' => null,
            ],
        ];
    }

    public function discardUnsavedChanges(): void
    {
        $this->resetErrorBag();
        $this->lockedFieldIdsCache = null;
        session()->forget(self::DRAFT_SESSION_KEY);

        if ($this->templateId !== null) {
            $template = $this->currentTemplate();

            if ($template === null) {
                $this->notifyError('Template could not be reloaded.');

                return;
            }

            $template->load([
                'fields' => static fn ($query) => $query->active()->orderBy('order_indx'),
            ]);
            $this->fillFromTemplate($template);
        } else {
            $this->newTemplate_name = '';
            $this->newTemplate_desc = null;
            $this->newTemplate_appliesToCase = true;
            $this->newTemplate_appliesToSession = false;
            $this->newTemplate_fields = [];
        }

        $this->dispatch('template-survey-designer-reset', [
            'schema' => $this->designerSurveySchema(),
            'lockedIds' => $this->designerLockedFieldIds(),
        ]);

        $this->notifySuccess('Unsaved changes discarded.');
    }

    public function cancelUrl(): string
    {
        return TemplatesList::getUrl(panel: 'physio');
    }

    public function summaryTotalQuestions(): int
    {
        return count($this->newTemplate_fields);
    }

    public function summaryRequiredQuestions(): int
    {
        return count(array_filter(
            $this->newTemplate_fields,
            static fn (array $field): bool => (bool) ($field['required'] ?? false),
        ));
    }

    public function isEditing(): bool
    {
        return $this->templateId !== null;
    }

    public function detailsUrl(): ?string
    {
        if (! $this->isEditing() || $this->templateId === null) {
            return null;
        }

        return TemplateDetails::getUrl([
            'template_id' => EncryptedId::encode((int) $this->templateId),
        ], panel: 'physio');
    }

    public function fieldsAreLocked(): bool
    {
        if (! $this->isEditing()) {
            return false;
        }

        $template = $this->currentTemplate();

        if ($template === null) {
            return false;
        }

        return ! $this->templateService->canMutateCustomTemplateFields($template, (int) auth()->id());
    }

    public function lockedFieldsMessage(): string
    {
        $count = $this->lockedFieldsUsageCount();

        $reference = match (true) {
            $count === 1 => '1 existing patient entry references some of these questions',
            $count > 1 => "{$count} existing patient entries reference some of these questions",
            default => 'Existing filled patient entries reference some of these questions',
        };

        return "{$reference}, so their wording and type are locked to protect that data. "
            .'You can still add new questions, reorder any question, and delete one — '
            .'deleting a question that already has answers archives it instead of removing it, so its answer history is kept.';
    }

    public function fieldContentIsLocked(array $field): bool
    {
        $fieldId = $field['id'] ?? null;

        if ($fieldId === null) {
            return false;
        }

        return in_array((int) $fieldId, $this->lockedFieldIds(), true);
    }

    private function lockedFieldsUsageCount(): int
    {
        $template = $this->currentTemplate();

        if ($template === null) {
            return 0;
        }

        return $this->formEntryService
            ->listCaseUsagesForTemplate((int) $template->id, (int) auth()->id())
            ->count();
    }

    /**
     * @return list<int>
     */
    private function lockedFieldIds(): array
    {
        if ($this->lockedFieldIdsCache !== null) {
            return $this->lockedFieldIdsCache;
        }

        $template = $this->currentTemplate();

        if ($template === null) {
            return $this->lockedFieldIdsCache = [];
        }

        return $this->lockedFieldIdsCache = $this->templateService->answeredFieldIds($template);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function rules(): array
    {
        return [
            'newTemplate_name' => ['required', 'string', 'min:1', 'max:255'],
            'newTemplate_appliesToCase' => ['boolean', $this->atLeastOneAppliesToRule()],
            'newTemplate_appliesToSession' => ['boolean'],
            'newTemplate_desc' => ['nullable', 'string', 'max:5000'],
            'newTemplate_fields' => ['required', 'array', 'min:1'],
            'newTemplate_fields.*.type' => ['required', TemplateFieldType::validationInRule()],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'newTemplate_name.required' => 'Template name is required.',
            'newTemplate_name.min' => 'Template name is required.',
            'newTemplate_name.max' => 'Template name may not exceed 255 characters.',
            'newTemplate_desc.max' => 'Description may not exceed 5000 characters.',
            'newTemplate_fields.required' => 'Add at least one field.',
            'newTemplate_fields.min' => 'Add at least one field.',
            'newTemplate_fields.*.type.required' => 'Field type is required.',
            'newTemplate_fields.*.type.in' => 'Invalid field type selected.',
        ];
    }

    private function normalizedDescription(): ?string
    {
        if ($this->newTemplate_desc === null) {
            return null;
        }

        $description = trim($this->newTemplate_desc);

        return $description !== '' ? $description : null;
    }

    private function fillFromTemplate(Template $template): void
    {
        $this->templateId = (int) $template->id;
        $this->newTemplate_name = (string) $template->name;
        $this->newTemplate_appliesToCase = (bool) $template->applies_to_case;
        $this->newTemplate_appliesToSession = (bool) $template->applies_to_session;
        $this->newTemplate_desc = $template->desc;
        $this->newTemplate_fields = $template->fields
            ->map(fn ($field): array => $this->fieldRowFromModel($field))
            ->values()
            ->all();
    }

    private function currentTemplate(): ?Template
    {
        if ($this->templateId === null) {
            return null;
        }

        return $this->templateService->findVisibleToTherapist($this->templateId, (int) auth()->id());
    }

    /**
     * @return array{id: int|null, label: string, type: string, required: bool, options: array<int, string>, scale_min: int, scale_max: int, scale_step: int}
     */
    private function emptyFieldRow(): array
    {
        return [
            'id' => null,
            'label' => '',
            'type' => TemplateFieldType::Text->value,
            'required' => false,
            'options' => [],
            'scale_min' => 0,
            'scale_max' => 10,
            'scale_step' => 1,
        ];
    }

    /**
     * @return array{id: int|null, label: string, type: string, required: bool, options: array<int, string>, scale_min: int, scale_max: int, scale_step: int}
     */
    private function fieldRowFromModel($field): array
    {
        $row = $this->emptyFieldRow();
        $optionJson = is_array($field->option_json) ? $field->option_json : [];
        $row['id'] = (int) $field->id;
        $row['label'] = (string) $field->label;
        $row['type'] = (string) $field->type;
        $row['required'] = (bool) $field->required;

        if (TemplateFieldType::tryFrom((string) $field->type)?->bearsOptions()) {
            $row['options'] = array_values(array_filter(
                array_map(static fn ($option): string => (string) $option, $optionJson['options'] ?? []),
                static fn (string $option): bool => $option !== '',
            ));
        }

        if (TemplateFieldType::tryFrom((string) $field->type)?->bearsScaleConfig()) {
            $row['scale_min'] = (int) ($optionJson['min'] ?? 0);
            $row['scale_max'] = (int) ($optionJson['max'] ?? 10);
            $row['scale_step'] = max(1, (int) ($optionJson['step'] ?? 1));
        }

        return $row;
    }

    private function storeDraftInSession(): void
    {
        session()->put(self::DRAFT_SESSION_KEY, [
            'templateId' => $this->templateId,
            'newTemplate_name' => $this->newTemplate_name,
            'newTemplate_appliesToCase' => $this->newTemplate_appliesToCase,
            'newTemplate_appliesToSession' => $this->newTemplate_appliesToSession,
            'newTemplate_desc' => $this->newTemplate_desc,
            'newTemplate_fields' => $this->newTemplate_fields,
        ]);
    }

    private function restoreDraftFromSession(): void
    {
        $draft = session()->get(self::DRAFT_SESSION_KEY);

        if (! is_array($draft)) {
            return;
        }

        if (($draft['templateId'] ?? null) !== $this->templateId) {
            return;
        }

        $this->newTemplate_name = (string) ($draft['newTemplate_name'] ?? $this->newTemplate_name);
        $this->newTemplate_appliesToCase = (bool) ($draft['newTemplate_appliesToCase'] ?? $this->newTemplate_appliesToCase);
        $this->newTemplate_appliesToSession = (bool) ($draft['newTemplate_appliesToSession'] ?? $this->newTemplate_appliesToSession);
        $this->newTemplate_desc = $draft['newTemplate_desc'] ?? $this->newTemplate_desc;
        $this->newTemplate_fields = is_array($draft['newTemplate_fields'] ?? null)
            ? array_values($draft['newTemplate_fields'])
            : $this->newTemplate_fields;
    }

    private function atLeastOneAppliesToRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            if ($this->newTemplate_appliesToCase || $this->newTemplate_appliesToSession) {
                return;
            }

            $fail('Select at least one template context.');
        };
    }
}
