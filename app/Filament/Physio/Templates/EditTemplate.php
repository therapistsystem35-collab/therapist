<?php

declare(strict_types=1);

namespace App\Filament\Physio\Templates;

use App\Core\Support\EncryptedId;
use App\Core\Support\Traits\DecryptsRouteIds;
use App\Domains\Templates\DTO\CreateCustomTemplateData;
use App\Domains\Templates\DTO\UpdateCustomTemplateData;
use App\Domains\Templates\Enums\TemplateFieldType;
use App\Domains\Templates\Enums\TemplatePublicationStatus;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Services\FormEntryService;
use App\Domains\Templates\Services\TemplateResponseService;
use App\Domains\Templates\Services\TemplateService;
use App\Domains\Templates\Support\TemplateAnswerValidator;
use App\Filament\Concerns\NotifiesWithFilament;
use App\Filament\Physio\Concerns\RequiresActiveTherapistSubscription;
use App\Filament\Physio\Pages\TemplatesList;
use App\Filament\Physio\Templates\Concerns\ManagesTemplateDesignerFields;
use App\Filament\Physio\Templates\Concerns\ManagesTemplateResponses;
use App\Filament\Physio\Templates\Concerns\ManagesTemplateSurveyPreview;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Throwable;

/**
 * Custom template create/edit page (Forms-style Questions + Responses).
 *
 * Persistence via TemplateService. Field-row + preview + responses chrome live in
 * ManagesTemplateDesignerFields / ManagesTemplateSurveyPreview / ManagesTemplateResponses.
 */
class EditTemplate extends Page
{
    use DecryptsRouteIds;
    use ManagesTemplateDesignerFields;
    use ManagesTemplateResponses;
    use ManagesTemplateSurveyPreview;
    use NotifiesWithFilament;
    use RequiresActiveTherapistSubscription;

    protected static ?string $navigationLabel = null;

    protected static ?string $slug = 'templates/create';

    protected static bool $shouldRegisterNavigation = false;

    protected static function deniesPageAccess(): bool
    {
        return TemplateManagementHold::active();
    }

    protected string $view = 'filament.physio.templates.edit-template';

    #[Locked]
    public ?int $templateId = null;

    #[Locked]
    public bool $questionsReadOnly = false;

    public string $templateStatus = 'draft';

    public string $newTemplate_name = '';

    public bool $newTemplate_appliesToCase = true;

    public bool $newTemplate_allowsRepeat = true;

    public bool $newTemplate_appliesToSession = false;

    public ?string $newTemplate_desc = null;

    /** @var list<int>|null */
    private ?array $lockedFieldIdsCache = null;

    protected TemplateService $templateService;

    protected FormEntryService $formEntryService;

    public function boot(
        TemplateService $templateService,
        FormEntryService $formEntryService,
        TemplateResponseService $templateResponseService,
    ): void {
        $this->templateService = $templateService;
        $this->formEntryService = $formEntryService;
        $this->templateResponseService = $templateResponseService;
    }

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $templateId = $this->decryptOptionalTemplateId();

        if ($templateId !== null && $templateId > 0) {
            $template = $this->templateService->findVisibleToTherapist($templateId, (int) auth()->id());

            abort_unless($template !== null, 404);
            $this->authorize('view', $template);

            $canEdit = $this->templateService->canEditCustomTemplateMetadata($template, (int) auth()->id());
            $this->questionsReadOnly = ! $canEdit;

            if ($canEdit) {
                $this->authorize('update', $template);
            }

            $this->fillFromTemplate($template);
        }
    }

    public function updated(string $propertyName): void
    {
        if ($this->questionsReadOnly) {
            return;
        }

        if (
            $propertyName !== 'newTemplate_name'
            && $propertyName !== 'newTemplate_desc'
            && $propertyName !== 'newTemplate_appliesToCase'
            && $propertyName !== 'newTemplate_appliesToSession'
            && $propertyName !== 'newTemplate_allowsRepeat'
        ) {
            return;
        }

        $this->validateOnly($propertyName);
    }

    /**
     * Single seed object for the Alpine template builder.
     *
     * @return array<string, mixed>
     */
    public function builderAlpineConfig(): array
    {
        $fields = $this->newTemplate_fields;

        return [
            'patientView' => $this->questionsReadOnly,
            'questionsReadOnly' => $this->questionsReadOnly,
            'activeIndex' => count($fields) > 0 ? 0 : null,
            'fields' => $fields,
            'lockedFieldIds' => $this->lockedFieldIds(),
            'canSaveDraft' => $this->canSaveDraft(),
            'templateStatus' => $this->templateStatus,
            'emptyFieldRow' => $this->templateService->emptyBuilderFieldRow(),
            'creatableTypeOptions' => collect(TemplateFieldType::creatable())
                ->reject(static fn (TemplateFieldType $type): bool => $type === TemplateFieldType::Section)
                ->map(static fn (TemplateFieldType $type): array => [
                    'value' => $type->value,
                    'label' => $type->builderMenuLabel(),
                ])
                ->values()
                ->all(),
            'typeChipOptions' => collect(TemplateFieldType::creatable())
                ->map(static fn (TemplateFieldType $type): array => [
                    'value' => $type->value,
                    'label' => $type->builderMenuLabel(),
                ])
                ->values()
                ->all(),
            'optionBearingTypes' => TemplateFieldType::optionBearingValues(),
            'scaleType' => TemplateFieldType::Scale->value,
            'sectionType' => TemplateFieldType::Section->value,
            'gridType' => TemplateFieldType::Grid->value,
            'booleanType' => TemplateFieldType::Boolean->value,
            'textareaType' => TemplateFieldType::Textarea->value,
            'dateType' => TemplateFieldType::Date->value,
            'numberType' => TemplateFieldType::Number->value,
            'multiselectType' => TemplateFieldType::Multiselect->value,
            'scaleValueMin' => TemplateAnswerValidator::SCALE_VALUE_MIN,
            'scaleValueMax' => TemplateAnswerValidator::SCALE_VALUE_MAX,
            'scaleStepMin' => TemplateAnswerValidator::SCALE_STEP_MIN,
            'scaleStepMax' => TemplateAnswerValidator::SCALE_STEP_MAX,
        ];
    }

    /**
     * Persist the template. Pass $fields from the Alpine draft; omit when
     * Livewire already holds the field state (feature tests).
     *
     * Alpine callers show the Filament toast from the returned payload.
     * Direct Livewire calls use Notification::send(), same as other physio pages.
     *
     * @param  list<array<string, mixed>>|null  $fields
     * @return array{ok: bool, fields?: list<array<string, mixed>>, lockedFieldIds?: list<int>, canSaveDraft?: bool, templateStatus?: string, errors?: array<string, list<string>>}
     */
    public function saveTemplate(?array $fields = null, string $publication = 'draft'): array
    {
        $fromClient = $fields !== null;

        if ($this->questionsReadOnly) {
            if (! $fromClient) {
                $this->notifyError('This template cannot be edited.');
            }

            return [
                'ok' => false,
                'errors' => [],
            ];
        }

        $status = TemplatePublicationStatus::tryFrom($publication);

        if ($status === null) {
            return $this->templateSaveFailure(
                $fromClient,
                'Choose draft or published.',
                ['status' => ['Choose draft or published.']],
            );
        }

        if ($fromClient) {
            $this->applyClientFields($fields);
        }

        $previousStatus = $this->templateStatus;

        try {
            $this->persistTemplate($status);
        } catch (ValidationException $exception) {
            $failure = $this->templateSaveFailure(
                $fromClient,
                $this->templateSaveFailureMessage($exception),
                $exception->errors(),
            );

            if (! $fromClient) {
                throw $exception;
            }

            return $failure;
        } catch (Throwable $throwable) {
            report($throwable);

            $message = trim($throwable->getMessage());

            return $this->templateSaveFailure(
                $fromClient,
                $message !== '' ? $message : 'Template could not be saved.',
                [],
            );
        }

        $message = $this->publicationSavedMessage($status, $previousStatus);

        if (! $fromClient) {
            $this->notifySuccess($message);
        }

        return [
            'ok' => true,
            'toast' => $this->templateToast('success', $message),
            'canSaveDraft' => $this->canSaveDraft(),
            'templateStatus' => $this->templateStatus,
            ...$this->builderFieldsSnapshot(),
        ];
    }

    /**
     * @param  array<string, list<string>>  $errors
     * @return array{ok: bool, errors: array<string, list<string>>, toast: array{status: string, title: string}}
     */
    private function templateSaveFailure(bool $fromClient, string $message, array $errors): array
    {
        if (! $fromClient) {
            $this->notifyError($message);
        }

        return [
            'ok' => false,
            'errors' => $errors,
            'toast' => $this->templateToast('danger', $message),
        ];
    }

    /**
     * @return array{status: string, title: string}
     */
    private function templateToast(string $status, string $title): array
    {
        return [
            'status' => $status,
            'title' => $title,
        ];
    }

    public function canSaveDraft(): bool
    {
        if ($this->questionsReadOnly) {
            return false;
        }

        if ($this->templateId === null) {
            return true;
        }

        $template = $this->currentTemplate();

        if ($template === null) {
            return false;
        }

        if ($template->status !== TemplatePublicationStatus::Published) {
            return true;
        }

        return ! $this->templateService->hasAnsweredData($template);
    }

    public function publicationLabel(): string
    {
        return TemplatePublicationStatus::tryFrom($this->templateStatus)?->label() ?? 'Draft';
    }

    private function publicationSavedMessage(TemplatePublicationStatus $status, string $previousStatus): string
    {
        if ($status === TemplatePublicationStatus::Published) {
            return $previousStatus === TemplatePublicationStatus::Published->value
                ? 'Changes saved.'
                : 'Template published.';
        }

        if ($previousStatus === TemplatePublicationStatus::Published->value) {
            return 'Template returned to draft.';
        }

        return 'Draft saved.';
    }

    private function templateSaveFailureMessage(ValidationException $exception): string
    {
        $statusMessages = $exception->errors()['status'] ?? null;
        $statusMessage = is_array($statusMessages) ? ($statusMessages[0] ?? null) : null;

        if (is_string($statusMessage) && $statusMessage !== '') {
            return $statusMessage;
        }

        $message = collect($exception->errors())->flatten()->first();

        return is_string($message) && $message !== ''
            ? $message
            : 'Template could not be saved.';
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     */
    public function previewTemplateFromClient(array $fields): void
    {
        $this->applyClientFields($fields);
        $this->previewTemplate();
    }

    /**
     * @throws ValidationException
     */
    private function persistTemplate(TemplatePublicationStatus $status): void
    {
        $this->validate($this->rules(), $this->messages());
        $fields = $this->templateService->normalizeCustomTemplateFields($this->newTemplate_fields);

        $wasCreate = $this->templateId === null;

        if ($wasCreate) {
            $this->authorize('create', Template::class);

            $template = $this->templateService->createCustomTemplate(new CreateCustomTemplateData(
                therapistId: (int) auth()->id(),
                name: trim($this->newTemplate_name),
                description: $this->normalizedDescription(),
                appliesToCase: $this->newTemplate_appliesToCase,
                appliesToSession: $this->newTemplate_appliesToSession,
                fields: $fields,
                status: $status,
                allowsRepeat: $this->newTemplate_allowsRepeat,
            ));
        } else {
            $existingTemplate = $this->templateService->findVisibleToTherapist(
                (int) $this->templateId,
                (int) auth()->id(),
            );

            abort_unless($existingTemplate !== null, 404);
            $this->authorize('update', $existingTemplate);

            $template = $this->templateService->updateCustomTemplate(new UpdateCustomTemplateData(
                templateId: $this->templateId,
                therapistId: (int) auth()->id(),
                name: trim($this->newTemplate_name),
                description: $this->normalizedDescription(),
                appliesToCase: $this->newTemplate_appliesToCase,
                appliesToSession: $this->newTemplate_appliesToSession,
                fields: $fields,
                status: $status,
                allowsRepeat: $this->newTemplate_allowsRepeat,
            ));
        }

        $this->lockedFieldIdsCache = null;
        $this->fillFromTemplate($template);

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

    /**
     * @return array{ok: bool, fields: list<array<string, mixed>>, lockedFieldIds: list<int>}
     */
    public function discardUnsavedChanges(): array
    {
        if ($this->questionsReadOnly) {
            return [
                'ok' => false,
                ...$this->builderFieldsSnapshot(),
            ];
        }

        $this->resetErrorBag();
        $this->lockedFieldIdsCache = null;

        if ($this->templateId !== null) {
            $template = $this->currentTemplate();

            if ($template === null) {
                return [
                    'ok' => false,
                    ...$this->builderFieldsSnapshot(),
                ];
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
            $this->newTemplate_allowsRepeat = true;
            $this->newTemplate_fields = [];
        }

        return [
            'ok' => true,
            ...$this->builderFieldsSnapshot(),
        ];
    }

    public function cancelUrl(): string
    {
        return TemplatesList::getUrl(panel: 'physio');
    }

    public function isEditing(): bool
    {
        return $this->templateId !== null;
    }

    public function canMutateQuestions(): bool
    {
        return ! $this->questionsReadOnly;
    }

    protected function lockedFieldsUsageCount(): int
    {
        $template = $this->currentTemplate();

        if ($template === null) {
            return 0;
        }

        return $this->formEntryService->countCaseUsagesForTemplate(
            (int) $template->id,
            (int) auth()->id(),
        );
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
            'newTemplate_allowsRepeat' => ['boolean'],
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
        $this->templateStatus = $template->status instanceof TemplatePublicationStatus
            ? $template->status->value
            : TemplatePublicationStatus::Published->value;
        $this->newTemplate_name = (string) $template->name;
        $this->newTemplate_appliesToCase = (bool) $template->applies_to_case;
        $this->newTemplate_appliesToSession = (bool) $template->applies_to_session;
        $this->newTemplate_allowsRepeat = (bool) $template->allows_repeat;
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
