<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Domains\Templates\Actions\CreateAdminTemplateAction;
use App\Domains\Templates\Actions\UpdateAdminTemplateAction;
use App\Domains\Templates\DTO\CreateAdminTemplateData;
use App\Domains\Templates\DTO\UpdateAdminTemplateData;
use App\Domains\Templates\Enums\TemplateLevel;
use App\Domains\Templates\Enums\TemplateType;
use App\Domains\Templates\Interface\Services\ITemplateService;
use App\Domains\Templates\Models\Template;
use App\Domains\Therapists\Interface\Repositories\ITherapistUserSelectRepository;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;
use UnitEnum;

class Templates extends Page
{
    /**
     * @var list<array{user_id: int, label: string}>
     */
    public array $activeTherapists = [];

    /**
     * @var array{
     *     owner_type: string,
     *     therapist_user_id: string,
     *     name: string,
     *     desc: string,
     *     type: string,
     *     level: string,
     *     is_default: string,
     * }
     */
    public array $createData = [
        'owner_type' => 'admin',
        'therapist_user_id' => '',
        'name' => '',
        'desc' => '',
        'type' => '',
        'level' => '',
        'is_default' => '1',
    ];

    public ?int $editingTemplateId = null;

    /**
     * @var array{
     *     template_id: int|string,
     *     owner_type: string,
     *     therapist_user_id: int|string,
     *     name: string,
     *     desc: string,
     *     type: string,
     *     level: string,
     *     is_default: string,
     * }
     */
    public array $editData = [
        'template_id' => '',
        'owner_type' => 'admin',
        'therapist_user_id' => '',
        'name' => '',
        'desc' => '',
        'type' => '',
        'level' => '',
        'is_default' => '1',
    ];

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static string|UnitEnum|null $navigationGroup = 'Library';

    protected static ?string $navigationLabel = 'Templates';

    protected static ?string $slug = 'templates';

    protected string $view = 'filament.admin.pages.templates';

    protected static ?string $title = 'Templates';

    protected static ?int $navigationSort = 12;

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return null;
    }

    protected CreateAdminTemplateAction $createAction;

    protected UpdateAdminTemplateAction $updateAction;

    protected ITemplateService $templateService;

    public function boot(
        CreateAdminTemplateAction $createAction,
        UpdateAdminTemplateAction $updateAction,
        ITemplateService $templateService,
    ): void {
        $this->createAction = $createAction;
        $this->updateAction = $updateAction;
        $this->templateService = $templateService;
    }

    public function mount(ITherapistUserSelectRepository $therapistUserSelectRepository): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $this->activeTherapists = $therapistUserSelectRepository->activeTherapistsForAdminSelectOrderedByLabel();
    }

    /**
     * @return array<string, int>
     */
    public static function fieldConstraints(): array
    {
        return [
            'name_min' => 1,
            'name_max' => 255,
            'desc_min' => 1,
            'desc_max' => 5000,
        ];
    }

    /**
     * @return Collection<int, \App\Domains\Templates\Models\Template>
     */
    public function getTemplatesProperty(): Collection
    {
        return $this->templateService->listAllForAdmin();
    }

    public function resetCreateForm(): void
    {
        $this->resetValidation();
        $this->createData = [
            'owner_type' => 'admin',
            'therapist_user_id' => '',
            'name' => '',
            'desc' => '',
            'type' => '',
            'level' => '',
            'is_default' => '1',
        ];
    }

    public function resetEditForm(): void
    {
        $this->resetValidation();
        $this->editingTemplateId = null;
        $this->editData = $this->defaultEditData();
    }

    /**
     * @return array<int, string>
     */
    public function therapistOptionsForSelect(?int $includeUserId = null): array
    {
        $options = [];

        foreach ($this->activeTherapists as $row) {
            $options[(int) $row['user_id']] = $row['label'];
        }

        if ($includeUserId !== null && ! array_key_exists($includeUserId, $options)) {
            $user = User::query()->find($includeUserId);

            if ($user !== null) {
                $options[$includeUserId] = $user->fullName().' (may be inactive)';
            }
        }

        return $options;
    }

    public function createTemplate(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $this->syncIsDefaultFromOwnerType();

        try {
            $this->validate($this->createOnlyRules(), $this->messages());
        } catch (ValidationException $exception) {
            $this->notifyValidationFailure($exception);

            throw $exception;
        }

        $admin = auth()->user();
        if (! $admin instanceof User) {
            $this->notifyCreateFailed('You must be signed in as an administrator.');

            return;
        }

        $isAdminOwner = $this->createData['owner_type'] === 'admin';
        $userId = $isAdminOwner
            ? (int) $admin->id
            : (int) $this->createData['therapist_user_id'];

        try {
            $this->createAction->execute(new CreateAdminTemplateData(
                userId: $userId,
                name: trim($this->createData['name']),
                description: trim($this->createData['desc']),
                type: $this->createData['type'],
                level: $this->createData['level'],
                isDefault: $isAdminOwner,
            ));
        } catch (Throwable $throwable) {
            $this->notifyCreateFailed(
                'An unexpected error occurred while creating the template. Please try again.',
            );

            throw $throwable;
        }

        $this->resetCreateForm();

        $this->dispatch('close-create-template-modal');

        Notification::make()
            ->title('Template created')
            ->success()
            ->send();
    }

    public function updateTemplate(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        if ($this->editingTemplateId === null || $this->editingTemplateId <= 0) {
            return;
        }

        $template = Template::query()
            ->with('user')
            ->findOrFail($this->editingTemplateId);

        $this->authorize('update', $template);
        $this->syncEditIsDefaultFromOwnerType();

        try {
            $this->validate($this->editOnlyRules(), $this->messages());
        } catch (ValidationException $exception) {
            $this->notifyValidationFailure($exception);

            throw $exception;
        }

        $admin = auth()->user();
        if (! $admin instanceof User) {
            $this->notifyCreateFailed('You must be signed in as an administrator.');

            return;
        }

        $isAdminOwner = $this->editData['owner_type'] === 'admin';
        $userId = $isAdminOwner
            ? (int) $admin->id
            : (int) $this->editData['therapist_user_id'];

        try {
            $this->updateAction->execute(new UpdateAdminTemplateData(
                templateId: (int) $this->editingTemplateId,
                userId: $userId,
                name: trim((string) $this->editData['name']),
                description: trim((string) $this->editData['desc']),
                type: (string) $this->editData['type'],
                level: (string) $this->editData['level'],
                isDefault: $isAdminOwner,
            ));
        } catch (Throwable $throwable) {
            Notification::make()
                ->title('Could not update template')
                ->body('An unexpected error occurred. Please try again.')
                ->danger()
                ->send();

            throw $throwable;
        }

        $this->resetEditForm();
        $this->dispatch('close-edit-template-modal');

        Notification::make()
            ->title('Template updated')
            ->success()
            ->send();
    }

    /**
     * @param array<string, mixed> $clientEditData
     */
    public function submitEditTemplateFromClient(int $templateId, array $clientEditData): void
    {
        if ($templateId <= 0) {
            return;
        }

        $this->editingTemplateId = $templateId;
        $this->editData = array_merge($this->defaultEditData(), $clientEditData, ['template_id' => $templateId]);
        $this->updateTemplate();
    }

    public function updated(string $propertyName, mixed $value = null): void
    {
        if (! str_starts_with($propertyName, 'createData.')
            && ! str_starts_with($propertyName, 'editData.')) {
            return;
        }

        if ($propertyName === 'createData.owner_type') {
            $this->syncIsDefaultFromOwnerType();
        }
        if ($propertyName === 'editData.owner_type') {
            $this->syncEditIsDefaultFromOwnerType();
        }

        $this->validateOnly($propertyName);
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        $c = self::fieldConstraints();

        return [
            'createData.owner_type' => ['required', 'string', Rule::in(['admin', 'therapist'])],
            'editData.owner_type' => ['required', 'string', Rule::in(['admin', 'therapist'])],
            'createData.therapist_user_id' => [
                'required_if:createData.owner_type,therapist',
                'nullable',
                'integer',
                Rule::exists('users', 'id')->where(function ($query): void {
                    $query
                        ->where('is_active', true)
                        ->where('role', UserRole::Therapist->value);
                }),
            ],
            'editData.therapist_user_id' => [
                'required_if:editData.owner_type,therapist',
                'nullable',
                'integer',
                Rule::exists('users', 'id')->where(function ($query): void {
                    $query
                        ->where('is_active', true)
                        ->where('role', UserRole::Therapist->value);
                }),
            ],
            'createData.name' => ['required', 'string', 'min:'.$c['name_min'], 'max:'.$c['name_max']],
            'editData.name' => ['required', 'string', 'min:'.$c['name_min'], 'max:'.$c['name_max']],
            'createData.desc' => ['required', 'string', 'min:'.$c['desc_min'], 'max:'.$c['desc_max']],
            'editData.desc' => ['required', 'string', 'min:'.$c['desc_min'], 'max:'.$c['desc_max']],
            'createData.type' => ['required', 'string', Rule::in(TemplateType::values())],
            'editData.type' => ['required', 'string', Rule::in(TemplateType::values())],
            'createData.level' => ['required', 'string', Rule::in(TemplateLevel::values())],
            'editData.level' => ['required', 'string', Rule::in(TemplateLevel::values())],
            'createData.is_default' => ['required', 'string', Rule::in(['0', '1'])],
            'editData.is_default' => ['required', 'string', Rule::in(['0', '1'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'createData.owner_type.required' => 'Please choose who owns this template.',
            'createData.owner_type.in' => 'Invalid owner selection.',
            'editData.owner_type.required' => 'Please choose who owns this template.',
            'editData.owner_type.in' => 'Invalid owner selection.',
            'createData.therapist_user_id.required_if' => 'Please select an active therapist.',
            'createData.therapist_user_id.exists' => 'Selected therapist is invalid or inactive.',
            'editData.therapist_user_id.required_if' => 'Please select an active therapist.',
            'editData.therapist_user_id.exists' => 'Selected therapist is invalid or inactive.',
            'createData.name.required' => 'Template name is required.',
            'createData.name.max' => 'Template name may not exceed 255 characters.',
            'editData.name.required' => 'Template name is required.',
            'editData.name.max' => 'Template name may not exceed 255 characters.',
            'createData.desc.required' => 'Description is required.',
            'createData.desc.max' => 'Description may not exceed 5000 characters.',
            'editData.desc.required' => 'Description is required.',
            'editData.desc.max' => 'Description may not exceed 5000 characters.',
            'createData.type.required' => 'Please select a template type.',
            'createData.type.in' => 'Invalid template type.',
            'editData.type.required' => 'Please select a template type.',
            'editData.type.in' => 'Invalid template type.',
            'createData.level.required' => 'Please select a template level.',
            'createData.level.in' => 'Invalid template level.',
            'editData.level.required' => 'Please select a template level.',
            'editData.level.in' => 'Invalid template level.',
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function createOnlyRules(): array
    {
        return array_filter(
            $this->rules(),
            static fn (string $key): bool => str_starts_with($key, 'createData.'),
            ARRAY_FILTER_USE_KEY,
        );
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function editOnlyRules(): array
    {
        return array_filter(
            $this->rules(),
            static fn (string $key): bool => str_starts_with($key, 'editData.'),
            ARRAY_FILTER_USE_KEY,
        );
    }

    private function syncIsDefaultFromOwnerType(): void
    {
        $this->createData['is_default'] = $this->createData['owner_type'] === 'admin' ? '1' : '0';
    }

    private function syncEditIsDefaultFromOwnerType(): void
    {
        $this->editData['is_default'] = $this->editData['owner_type'] === 'admin' ? '1' : '0';
    }

    /**
     * @return array{
     *     template_id: int|string,
     *     owner_type: string,
     *     therapist_user_id: int|string,
     *     name: string,
     *     desc: string,
     *     type: string,
     *     level: string,
     *     is_default: string,
     * }
     */
    private function defaultEditData(): array
    {
        return [
            'template_id' => '',
            'owner_type' => 'admin',
            'therapist_user_id' => '',
            'name' => '',
            'desc' => '',
            'type' => '',
            'level' => '',
            'is_default' => '1',
        ];
    }

    private function notifyValidationFailure(ValidationException $exception): void
    {
        $messages = collect($exception->errors())
            ->flatten()
            ->take(4)
            ->implode("\n");

        Notification::make()
            ->title('Please fix the highlighted fields')
            ->body($messages !== '' ? $messages : null)
            ->danger()
            ->send();
    }

    private function notifyCreateFailed(?string $message = null): void
    {
        Notification::make()
            ->title('Could not create template')
            ->body($message ?? 'Please correct the errors and try again.')
            ->danger()
            ->send();
    }
}
