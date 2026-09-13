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
use App\Domains\Templates\Services\FormEntryService;
use App\Domains\Templates\Services\TemplateService;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Support\SurveyJsTemplateMapper;
use App\Filament\Concerns\NotifiesWithFilament;
use App\Filament\Physio\Concerns\RequiresActiveTherapistSubscription;
use App\Filament\Physio\Pages\TemplatesList;
use App\Filament\Physio\Templates\Concerns\ManagesTemplateDesignerFields;
use App\Filament\Physio\Templates\Concerns\ManagesTemplateSurveyPreview;
use App\Filament\Physio\Templates\TemplateDetails;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Throwable;

/**
 * Custom template create/edit page.
 *
 * Remaining bulk is SurveyJS designer chrome + locked-field messaging (UI-only).
 * Persistence/orchestration is via TemplateService + create/update Actions.
 * Field-row + preview presentation live in ManagesTemplateDesignerFields /
 * ManagesTemplateSurveyPreview.
 */
class EditTemplate extends Page
{
    use DecryptsRouteIds;
    use ManagesTemplateDesignerFields;
    use ManagesTemplateSurveyPreview;
    use NotifiesWithFilament;
    use RequiresActiveTherapistSubscription;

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

    /** @var list<int>|null */
    private ?array $lockedFieldIdsCache = null;

    protected CreateCustomTemplateAction $createAction;

    protected UpdateCustomTemplateAction $updateAction;

    protected TemplateService $templateService;

    protected FormEntryService $formEntryService;

    public function boot(
        CreateCustomTemplateAction $createAction,
        UpdateCustomTemplateAction $updateAction,
        TemplateService $templateService,
        FormEntryService $formEntryService,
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

            $this->authorize('update', $template);

            $this->fillFromTemplate($template);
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

    public function saveTemplate(): void
    {
        try {
            $this->validate($this->rules(), $this->messages());
            $fields = $this->templateService->normalizeCustomTemplateFields($this->newTemplate_fields);

            $wasCreate = $this->templateId === null;

            if ($wasCreate) {
                $this->authorize('create', Template::class);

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
                $existingTemplate = $this->templateService->findVisibleToTherapist(
                    (int) $this->templateId,
                    (int) auth()->id(),
                );

                abort_unless($existingTemplate !== null, 404);
                $this->authorize('update', $existingTemplate);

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
        } catch (ValidationException $exception) {
            $this->notifyValidationFailure($exception);

            throw $exception;
        } catch (Throwable $throwable) {
            $message = trim($throwable->getMessage());
            $this->notifyError($message !== '' ? $message : 'Template could not be saved.');

            return;
        }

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

    protected function lockedFieldsUsageCount(): int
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
    protected function lockedFieldIds(): array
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
        $this->newTemplate_fields = $this->templateService->builderFieldRowsFromTemplate($template);
    }

    protected function currentTemplate(): ?Template
    {
        if ($this->templateId === null) {
            return null;
        }

        return $this->templateService->findVisibleToTherapist($this->templateId, (int) auth()->id());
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

    protected static function navigationVisibleByDefault(): bool
    {
        return false;
    }
}
