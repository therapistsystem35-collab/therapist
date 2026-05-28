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
use Filament\Actions\Action;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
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

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static string|UnitEnum|null $navigationGroup = 'MANAGEMENT';

    protected static ?string $navigationLabel = 'Templates';

    protected static ?string $slug = 'templates';

    protected string $view = 'filament.admin.pages.templates';

    protected static ?string $title = 'Templates';

    protected static ?int $navigationSort = 12;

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

    public function editTemplateAction(): Action
    {
        return Action::make('editTemplate')
            ->label('Edit')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->color('gray')
            ->modalHeading(fn (Template $record): string => 'Edit template')
            ->modalDescription(fn (Template $record): string => 'Update metadata for “'.$record->name.'”.')
            ->modalSubmitActionLabel('Save changes')
            ->modalWidth(Width::TwoExtraLarge)
            ->model(Template::class)
            ->record(fn (array $arguments): Template => Template::query()
                ->with('user')
                ->findOrFail($arguments['templateId']))
            ->fillForm(function (Template $record): array {
                $owner = $record->user;
                $isAdminOwner = $owner?->isAdmin() ?? $record->is_default;

                return [
                    'owner_type' => $isAdminOwner ? 'admin' : 'therapist',
                    'therapist_user_id' => $isAdminOwner ? null : $owner?->id,
                    'name' => $record->name,
                    'desc' => $record->desc,
                    'type' => $record->type instanceof TemplateType
                        ? $record->type->value
                        : (string) $record->type,
                    'level' => $record->level instanceof TemplateLevel
                        ? $record->level->value
                        : (string) $record->level,
                ];
            })
            ->schema([
                Section::make('Ownership')
                    ->description('Platform defaults are owned by you; therapist templates belong to one active therapist.')
                    ->schema([
                        ToggleButtons::make('owner_type')
                            ->label('Assigned to')
                            ->options([
                                'admin' => 'Me (administrator)',
                                'therapist' => 'Therapist',
                            ])
                            ->inline()
                            ->required()
                            ->live(),
                        Select::make('therapist_user_id')
                            ->label('Therapist')
                            ->options(fn (Get $get): array => $this->therapistOptionsForSelect(
                                filled($get('therapist_user_id')) ? (int) $get('therapist_user_id') : null,
                            ))
                            ->searchable()
                            ->placeholder('Select an active therapist')
                            ->visible(fn (Get $get): bool => $get('owner_type') === 'therapist')
                            ->required(fn (Get $get): bool => $get('owner_type') === 'therapist'),
                        Placeholder::make('is_default_hint')
                            ->label('Platform default')
                            ->content(fn (Get $get): string => $get('owner_type') === 'admin'
                                ? 'Yes — this template is a platform default.'
                                : 'No — therapist-owned template.'),
                    ])
                    ->columns(1),
                Section::make('Details')
                    ->schema([
                        TextInput::make('name')
                            ->label('Template name')
                            ->required()
                            ->minLength(self::fieldConstraints()['name_min'])
                            ->maxLength(self::fieldConstraints()['name_max']),
                        Textarea::make('desc')
                            ->label('Description')
                            ->required()
                            ->minLength(self::fieldConstraints()['desc_min'])
                            ->maxLength(self::fieldConstraints()['desc_max'])
                            ->rows(4),
                        Grid::make(2)
                            ->schema([
                                Select::make('type')
                                    ->label('Type')
                                    ->options(collect(TemplateType::cases())
                                        ->mapWithKeys(fn (TemplateType $type): array => [$type->value => $type->label()])
                                        ->all())
                                    ->required()
                                    ->native(false),
                                Select::make('level')
                                    ->label('Level')
                                    ->options(collect(TemplateLevel::cases())
                                        ->mapWithKeys(fn (TemplateLevel $level): array => [$level->value => $level->label()])
                                        ->all())
                                    ->required()
                                    ->native(false),
                            ]),
                    ]),
            ])
            ->action(function (array $data, Template $record): void {
                abort_unless(auth()->user()?->isAdmin(), 403);

                $admin = auth()->user();
                if (! $admin instanceof User) {
                    Notification::make()
                        ->title('Could not update template')
                        ->body('You must be signed in as an administrator.')
                        ->danger()
                        ->send();

                    return;
                }

                $isAdminOwner = ($data['owner_type'] ?? '') === 'admin';
                $userId = $isAdminOwner
                    ? (int) $admin->id
                    : (int) ($data['therapist_user_id'] ?? 0);

                if (! $isAdminOwner && $userId <= 0) {
                    Notification::make()
                        ->title('Could not update template')
                        ->body('Please select an active therapist.')
                        ->danger()
                        ->send();

                    return;
                }

                try {
                    $this->updateAction->execute(new UpdateAdminTemplateData(
                        templateId: (int) $record->id,
                        userId: $userId,
                        name: trim((string) $data['name']),
                        description: trim((string) $data['desc']),
                        type: (string) $data['type'],
                        level: (string) $data['level'],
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

                Notification::make()
                    ->title('Template updated')
                    ->success()
                    ->send();
            });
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

    public function updated(string $propertyName, mixed $value = null): void
    {
        if (! str_starts_with($propertyName, 'createData.')) {
            return;
        }

        if ($propertyName === 'createData.owner_type') {
            $this->syncIsDefaultFromOwnerType();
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
            'createData.name' => ['required', 'string', 'min:'.$c['name_min'], 'max:'.$c['name_max']],
            'createData.desc' => ['required', 'string', 'min:'.$c['desc_min'], 'max:'.$c['desc_max']],
            'createData.type' => ['required', 'string', Rule::in(TemplateType::values())],
            'createData.level' => ['required', 'string', Rule::in(TemplateLevel::values())],
            'createData.is_default' => ['required', 'string', Rule::in(['0', '1'])],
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
            'createData.therapist_user_id.required_if' => 'Please select an active therapist.',
            'createData.therapist_user_id.exists' => 'Selected therapist is invalid or inactive.',
            'createData.name.required' => 'Template name is required.',
            'createData.name.max' => 'Template name may not exceed 255 characters.',
            'createData.desc.required' => 'Description is required.',
            'createData.desc.max' => 'Description may not exceed 5000 characters.',
            'createData.type.required' => 'Please select a template type.',
            'createData.type.in' => 'Invalid template type.',
            'createData.level.required' => 'Please select a template level.',
            'createData.level.in' => 'Invalid template level.',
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

    private function syncIsDefaultFromOwnerType(): void
    {
        $this->createData['is_default'] = $this->createData['owner_type'] === 'admin' ? '1' : '0';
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
