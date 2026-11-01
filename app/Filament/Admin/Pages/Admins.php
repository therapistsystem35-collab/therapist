<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Domains\Users\Actions\CreateAdminUserAction;
use App\Domains\Users\Actions\UpdateAdminUserAction;
use App\Domains\Users\DTO\CreateAdminUserData;
use App\Domains\Users\DTO\UpdateAdminUserData;
use App\Domains\Users\Exceptions\AdminUserNotFoundException;
use App\Domains\Users\Exceptions\InvalidAdminUserDataException;
use App\Domains\Users\Models\User;
use App\Domains\Users\Repositories\AdminUserRepository;
use App\Domains\Users\Support\AdminUserFieldGuard;
use App\Domains\Users\Support\PersonNameRules;
use App\Domains\Users\Support\UserCredentialGuard;
use App\Http\Controllers\Spa\SpaController;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\WithPagination;
use Throwable;
use UnitEnum;

class Admins extends Page
{
    use WithPagination;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-shield-check';

    protected static string|UnitEnum|null $navigationGroup = 'People';

    protected static ?string $navigationLabel = 'Admins';

    protected static ?string $slug = 'admins';

    protected string $view = 'filament.admin.pages.admins';

    protected static ?string $title = 'Admins';

    protected static ?int $navigationSort = 9;

    /**
     * @var array{
     *     first_name: string,
     *     middle_name: string,
     *     last_name: string,
     *     email: string,
     *     phone: string,
     *     password: string,
     *     password_confirmation: string
     * }
     */
    public array $createData = [
        'first_name' => '',
        'middle_name' => '',
        'last_name' => '',
        'email' => '',
        'phone' => '',
        'password' => '',
        'password_confirmation' => '',
    ];

    public ?int $editingAdminId = null;

    /**
     * @var array{
     *     first_name: string,
     *     middle_name: string,
     *     last_name: string,
     *     email: string,
     *     phone: string,
     *     password: string,
     *     password_confirmation: string
     * }
     */
    public array $editData = [
        'first_name' => '',
        'middle_name' => '',
        'last_name' => '',
        'email' => '',
        'phone' => '',
        'password' => '',
        'password_confirmation' => '',
    ];

    protected CreateAdminUserAction $createAdminUserAction;

    protected UpdateAdminUserAction $updateAdminUserAction;

    protected AdminUserRepository $adminUserRepository;

    public function boot(
        CreateAdminUserAction $createAdminUserAction,
        UpdateAdminUserAction $updateAdminUserAction,
        AdminUserRepository $adminUserRepository,
    ): void {
        $this->createAdminUserAction = $createAdminUserAction;
        $this->updateAdminUserAction = $updateAdminUserAction;
        $this->adminUserRepository = $adminUserRepository;
    }

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->can('viewAny', User::class);
    }

    public function mount(): void
    {
        $this->authorize('viewAny', User::class);

        if (config('theralink.react_preview') && SpaController::previewAllowsUser(request())) {
            $this->redirect('/next/admin-dashboard/admins', navigate: false);
        }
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
     * @return LengthAwarePaginator<int, User>
     */
    public function getAdminsProperty(): LengthAwarePaginator
    {
        return $this->adminUserRepository->paginateAdmins($this->getPage());
    }

    public function resetCreateForm(): void
    {
        $this->resetValidation();
        $this->createData = $this->defaultCreateData();
    }

    public function resetEditForm(): void
    {
        $this->resetValidation();
        $this->editingAdminId = null;
        $this->editData = $this->defaultEditData();
    }

    public function updated(string $propertyName, mixed $value = null): void
    {
        if (str_starts_with($propertyName, 'createData.')) {
            $this->validateOnly($propertyName, $this->createRules(), $this->messages());

            return;
        }

        if (str_starts_with($propertyName, 'editData.')) {
            $this->validateOnly($propertyName, $this->editRules(), $this->messages());
        }
    }

    public function createAdmin(): void
    {
        $this->authorize('create', User::class);

        $actor = Auth::user();
        if (! $actor instanceof User) {
            $this->notifyCreateFailed('You must be signed in as an administrator.');

            return;
        }

        try {
            $this->validate($this->createRules(), $this->messages());
        } catch (ValidationException $exception) {
            $this->notifyValidationFailure($exception);

            throw $exception;
        }

        try {
            $this->createAdminUserAction->execute(CreateAdminUserData::fromArray([
                ...$this->createData,
                'actor_id' => (int) $actor->id,
            ]));
        } catch (InvalidAdminUserDataException $exception) {
            $this->addCredentialError('createData', $exception->getMessage());
            $this->notifyCreateFailed($exception->getMessage());

            return;
        } catch (Throwable $throwable) {
            $this->notifyCreateFailed('An unexpected error occurred while creating the admin. Please try again.');

            throw $throwable;
        }

        $this->resetCreateForm();
        $this->resetPage();

        Notification::make()
            ->title('Admin created')
            ->success()
            ->send();

        $this->dispatch('close-create-admin-modal');
    }

    public function updateAdmin(): void
    {
        if ($this->editingAdminId === null || $this->editingAdminId <= 0) {
            return;
        }

        $target = $this->adminUserRepository->findAdminById($this->editingAdminId);

        if ($target === null) {
            $this->notifyAdminNotFound();
            $this->resetEditForm();
            $this->dispatch('close-edit-admin-modal');

            return;
        }

        $this->authorize('update', $target);

        $actor = Auth::user();
        if (! $actor instanceof User) {
            $this->notifyUpdateFailed('You must be signed in as an administrator.');

            return;
        }

        try {
            $this->validate($this->editRules(), $this->messages());
        } catch (ValidationException $exception) {
            $this->notifyValidationFailure($exception);

            throw $exception;
        }

        try {
            $this->updateAdminUserAction->execute(UpdateAdminUserData::fromArray([
                ...$this->editData,
                'user_id' => (int) $this->editingAdminId,
                'actor_id' => (int) $actor->id,
            ]));
        } catch (AdminUserNotFoundException) {
            $this->notifyAdminNotFound();
            $this->resetEditForm();
            $this->dispatch('close-edit-admin-modal');

            return;
        } catch (InvalidAdminUserDataException $exception) {
            $this->addCredentialError('editData', $exception->getMessage());
            $this->notifyUpdateFailed($exception->getMessage());

            return;
        } catch (Throwable $throwable) {
            $this->notifyUpdateFailed('An unexpected error occurred while updating the admin. Please try again.');

            throw $throwable;
        }

        $this->resetEditForm();

        Notification::make()
            ->title('Admin updated')
            ->success()
            ->send();

        $this->dispatch('close-edit-admin-modal');
    }

    /**
     * @param  array<string, mixed>  $clientEditData
     */
    public function submitEditAdminFromClient(int $id, array $clientEditData): void
    {
        if ($id <= 0) {
            return;
        }

        $this->editingAdminId = $id;
        $this->editData = array_merge($this->defaultEditData(), $clientEditData);

        $this->updateAdmin();
    }

    /**
     * @return array{
     *     first_name: string,
     *     middle_name: string,
     *     last_name: string,
     *     email: string,
     *     phone: string,
     *     password: string,
     *     password_confirmation: string
     * }
     */
    private function defaultCreateData(): array
    {
        return [
            'first_name' => '',
            'middle_name' => '',
            'last_name' => '',
            'email' => '',
            'phone' => '',
            'password' => '',
            'password_confirmation' => '',
        ];
    }

    /**
     * @return array{
     *     first_name: string,
     *     middle_name: string,
     *     last_name: string,
     *     email: string,
     *     phone: string,
     *     password: string,
     *     password_confirmation: string
     * }
     */
    private function defaultEditData(): array
    {
        return $this->defaultCreateData();
    }

    /**
     * @return array<string, mixed>
     */
    private function createRules(): array
    {
        return [
            'createData.first_name' => PersonNameRules::required(),
            'createData.middle_name' => PersonNameRules::optional(),
            'createData.last_name' => PersonNameRules::required(),
            'createData.email' => ['required', 'email:rfc', 'max:255', UserCredentialGuard::uniqueEmailRule()],
            'createData.phone' => [
                'required',
                'string',
                'regex:'.AdminUserFieldGuard::E164_PATTERN,
                UserCredentialGuard::uniquePhoneRule(),
            ],
            'createData.password' => [
                'required',
                'string',
                'min:'.AdminUserFieldGuard::PASSWORD_MIN_LENGTH,
                'max:'.AdminUserFieldGuard::PASSWORD_MAX_LENGTH,
                'confirmed',
            ],
            'createData.password_confirmation' => ['required', 'string'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function editRules(): array
    {
        $ignoreUserId = $this->editingAdminId;

        return [
            'editData.first_name' => PersonNameRules::required(),
            'editData.middle_name' => PersonNameRules::optional(),
            'editData.last_name' => PersonNameRules::required(),
            'editData.email' => [
                'required',
                'email:rfc',
                'max:255',
                UserCredentialGuard::uniqueEmailRule($ignoreUserId),
            ],
            'editData.phone' => [
                'required',
                'string',
                'regex:'.AdminUserFieldGuard::E164_PATTERN,
                UserCredentialGuard::uniquePhoneRule($ignoreUserId),
            ],
            'editData.password' => [
                'nullable',
                'string',
                'min:'.AdminUserFieldGuard::PASSWORD_MIN_LENGTH,
                'max:'.AdminUserFieldGuard::PASSWORD_MAX_LENGTH,
                'confirmed',
            ],
            'editData.password_confirmation' => ['nullable', 'string', 'required_with:editData.password'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function messages(): array
    {
        return [
            'createData.first_name.required' => PersonNameRules::messages('First name')['required'],
            'createData.first_name.min' => PersonNameRules::messages('First name')['min'],
            'createData.first_name.max' => PersonNameRules::messages('First name')['max'],
            'createData.first_name.regex' => PersonNameRules::messages('First name')['regex'],
            'createData.middle_name.max' => PersonNameRules::messages('Middle name')['max'],
            'createData.middle_name.regex' => PersonNameRules::messages('Middle name')['regex'],
            'createData.last_name.required' => PersonNameRules::messages('Last name')['required'],
            'createData.last_name.min' => PersonNameRules::messages('Last name')['min'],
            'createData.last_name.max' => PersonNameRules::messages('Last name')['max'],
            'createData.last_name.regex' => PersonNameRules::messages('Last name')['regex'],
            'createData.email.required' => 'Email is required.',
            'createData.email.email' => 'Please enter a valid email address.',
            'createData.email.unique' => 'This email is already registered.',
            'createData.phone.required' => 'Phone number is required.',
            'createData.phone.regex' => 'Phone number must be in E.164 format.',
            'createData.phone.unique' => 'This phone number is already registered.',
            'createData.password.required' => 'Password is required.',
            'createData.password.min' => 'Password must be at least '.AdminUserFieldGuard::PASSWORD_MIN_LENGTH.' characters.',
            'createData.password.max' => 'Password must not exceed '.AdminUserFieldGuard::PASSWORD_MAX_LENGTH.' characters.',
            'createData.password.confirmed' => 'Password confirmation does not match.',
            'createData.password_confirmation.required' => 'Please confirm the password.',
            'editData.first_name.required' => PersonNameRules::messages('First name')['required'],
            'editData.first_name.min' => PersonNameRules::messages('First name')['min'],
            'editData.first_name.max' => PersonNameRules::messages('First name')['max'],
            'editData.first_name.regex' => PersonNameRules::messages('First name')['regex'],
            'editData.middle_name.max' => PersonNameRules::messages('Middle name')['max'],
            'editData.middle_name.regex' => PersonNameRules::messages('Middle name')['regex'],
            'editData.last_name.required' => PersonNameRules::messages('Last name')['required'],
            'editData.last_name.min' => PersonNameRules::messages('Last name')['min'],
            'editData.last_name.max' => PersonNameRules::messages('Last name')['max'],
            'editData.last_name.regex' => PersonNameRules::messages('Last name')['regex'],
            'editData.email.required' => 'Email is required.',
            'editData.email.email' => 'Please enter a valid email address.',
            'editData.email.unique' => 'This email is already registered.',
            'editData.phone.required' => 'Phone number is required.',
            'editData.phone.regex' => 'Phone number must be in E.164 format.',
            'editData.phone.unique' => 'This phone number is already registered.',
            'editData.password.min' => 'Password must be at least '.AdminUserFieldGuard::PASSWORD_MIN_LENGTH.' characters.',
            'editData.password.max' => 'Password must not exceed '.AdminUserFieldGuard::PASSWORD_MAX_LENGTH.' characters.',
            'editData.password.confirmed' => 'Password confirmation does not match.',
            'editData.password_confirmation.required_with' => 'Please confirm the password.',
        ];
    }

    private function addCredentialError(string $prefix, string $message): void
    {
        if (str_contains(strtolower($message), 'phone')) {
            $this->addError("{$prefix}.phone", $message);

            return;
        }

        if (str_contains(strtolower($message), 'email')) {
            $this->addError("{$prefix}.email", $message);

            return;
        }

        $this->addError("{$prefix}.email", $message);
    }

    private function notifyValidationFailure(ValidationException $exception): void
    {
        Notification::make()
            ->title('Please fix the highlighted fields')
            ->body($exception->validator->errors()->first() ?: 'Check the form and try again.')
            ->danger()
            ->send();
    }

    private function notifyCreateFailed(string $body): void
    {
        Notification::make()
            ->title('Could not create admin')
            ->body($body)
            ->danger()
            ->send();
    }

    private function notifyUpdateFailed(string $body): void
    {
        Notification::make()
            ->title('Could not update admin')
            ->body($body)
            ->danger()
            ->send();
    }

    private function notifyAdminNotFound(): void
    {
        Notification::make()
            ->title('Admin not found')
            ->body('That admin account is no longer available.')
            ->danger()
            ->send();
    }
}
