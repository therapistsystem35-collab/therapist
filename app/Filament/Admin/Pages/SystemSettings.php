<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Domains\Settings\Actions\UpdateBrandingSettingsAction;
use App\Domains\Settings\Actions\UpdateGeneralSettingsAction;
use App\Domains\Settings\Actions\UpdateNotificationSettingsAction;
use App\Domains\Settings\Actions\UpdateUploadSettingsAction;
use App\Domains\Settings\DTO\UpdateBrandingSettingsDTO;
use App\Domains\Settings\DTO\UpdateGeneralSettingsDTO;
use App\Domains\Settings\DTO\UpdateNotificationSettingsDTO;
use App\Domains\Settings\DTO\UpdateUploadSettingsDTO;
use App\Domains\Settings\Interface\Services\IAdminSettingService;
use App\Domains\Settings\Support\UploadAllowedExtensions;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;
use UnitEnum;

class SystemSettings extends Page
{
    private const int SESSION_TIMEOUT_MIN_MINUTES = 5;

    private const int SESSION_TIMEOUT_MAX_MINUTES = 1440;

    private const int SYSTEM_NAME_MAX_LENGTH = 120;

    private const int EMAIL_SIGNATURE_MAX_LENGTH = 500;

    protected static ?string $slug = 'settings';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static string|UnitEnum|null $navigationGroup = 'CONFIGURATION';

    protected string $view = 'filament.admin.pages.settings';

    protected static ?string $navigationLabel = 'Settings';

    protected static ?string $title = 'Settings';

    protected static ?int $navigationSort = 40;

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return null;
    }

    /** @var array{system_name: string, time_zone: string, session_timeout: int, maintenance_mode: bool} */
    public array $formGeneral = [
        'system_name' => '',
        'time_zone' => 'UTC',
        'session_timeout' => 30,
        'maintenance_mode' => false,
    ];

    /** @var array{primary_color: string, email_signature: string} */
    public array $formBranding = [
        'primary_color' => '#3e6ab3',
        'email_signature' => '',
    ];

    /** @var array{max_upload_size: int, allowed_file_types: list<string>} */
    public array $formUpload = [
        'max_upload_size' => 20,
        'allowed_file_types' => [],
    ];

    /** @var array{payment_reminder: bool, expiry_reminders: bool} */
    public array $formNotifications = [
        'payment_reminder' => true,
        'expiry_reminders' => true,
    ];

    public function mount(IAdminSettingService $service): void
    {
        $row = $service->getOrCreate();

        $this->authorize('update', $row);

        $this->formGeneral = [
            'system_name' => (string) $row->system_name,
            'time_zone' => (string) $row->time_zone,
            'session_timeout' => (int) $row->session_timeout,
            'maintenance_mode' => (bool) $row->maintenance_mode,
        ];

        $this->formBranding = [
            'primary_color' => (string) $row->primary_color,
            'email_signature' => (string) ($row->email_signature ?? ''),
        ];

        $allowed = is_array($row->allowed_file_types) ? $row->allowed_file_types : [];
        $whitelist = array_flip(UploadAllowedExtensions::extensions());
        $normalized = [];
        foreach ($allowed as $item) {
            $ext = strtolower(trim((string) $item));
            if ($ext !== '' && isset($whitelist[$ext]) && ! in_array($ext, $normalized, true)) {
                $normalized[] = $ext;
            }
        }
        if ($normalized === []) {
            $normalized = ['pdf', 'jpg', 'png', 'docx'];
        }

        $this->formUpload = [
            'max_upload_size' => (int) $row->max_upload_size,
            'allowed_file_types' => $normalized,
        ];

        $this->formNotifications = [
            'payment_reminder' => (bool) $row->payment_reminder,
            'expiry_reminders' => (bool) $row->expiry_reminders,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return array_merge(parent::getViewData(), [
            'uploadExtensionLabels' => UploadAllowedExtensions::labels(),
            'uploadExtensionsOrdered' => UploadAllowedExtensions::extensions(),
            'sessionTimeoutMinMinutes' => self::SESSION_TIMEOUT_MIN_MINUTES,
            'sessionTimeoutMaxMinutes' => self::SESSION_TIMEOUT_MAX_MINUTES,
            'systemNameMaxLength' => self::SYSTEM_NAME_MAX_LENGTH,
            'emailSignatureMaxLength' => self::EMAIL_SIGNATURE_MAX_LENGTH,
        ]);
    }

    public function updated(string $propertyName): void
    {
        $validateOnChange = [
            'formGeneral.system_name',
            'formGeneral.time_zone',
            'formGeneral.session_timeout',
            'formBranding.primary_color',
            'formBranding.email_signature',
            'formUpload.max_upload_size',
            'formUpload.allowed_file_types',
        ];

        if (! in_array($propertyName, $validateOnChange, true)) {
            return;
        }

        try {
            $this->validateOnly($propertyName);
        } catch (ValidationException) {
            // Field-level errors only (no toast while typing).
        }
    }

    /**
     * Used by Livewire for {@see validateOnly()} across settings forms.
     *
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            ...$this->generalValidationRules(),
            ...$this->brandingValidationRules(),
            ...$this->uploadValidationRules(),
            ...$this->notificationsValidationRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function validationMessages(): array
    {
        return [
            'formBranding.primary_color.regex' => 'Use # followed by exactly 6 hexadecimal digits (e.g. #3e6ab3).',
            'formUpload.allowed_file_types.required' => 'Select at least one allowed file type.',
            'formUpload.allowed_file_types.min' => 'Select at least one allowed file type.',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'formGeneral.system_name' => 'system name',
            'formGeneral.time_zone' => 'time zone',
            'formGeneral.session_timeout' => 'session timeout',
            'formGeneral.maintenance_mode' => 'maintenance mode',
            'formBranding.primary_color' => 'primary color',
            'formBranding.email_signature' => 'email signature',
            'formUpload.max_upload_size' => 'max upload size',
            'formUpload.allowed_file_types' => 'allowed file types',
            'formNotifications.payment_reminder' => 'payment reminders',
            'formNotifications.expiry_reminders' => 'expiry reminders',
        ];
    }

    public function saveGeneral(UpdateGeneralSettingsAction $action, IAdminSettingService $service): void
    {
        $this->authorize('update', $service->getOrCreate());

        try {
            $this->validate($this->generalValidationRules(), $this->validationMessages(), $this->validationAttributes());
        } catch (ValidationException $e) {
            $this->notifyValidationFailure($e);
            throw $e;
        }

        try {
            $action->execute(UpdateGeneralSettingsDTO::fromArray($this->formGeneral));
            $this->notifySaved('General settings');
        } catch (Throwable $e) {
            $this->notifySaveFailed($e);
        }
    }

    public function saveBranding(UpdateBrandingSettingsAction $action, IAdminSettingService $service): void
    {
        $this->authorize('update', $service->getOrCreate());

        try {
            $this->validate($this->brandingValidationRules(), $this->validationMessages(), $this->validationAttributes());
        } catch (ValidationException $e) {
            $this->notifyValidationFailure($e);
            throw $e;
        }

        try {
            $action->execute(UpdateBrandingSettingsDTO::fromArray($this->formBranding));
            $this->notifySaved('Branding');
        } catch (Throwable $e) {
            $this->notifySaveFailed($e);
        }
    }

    public function saveUpload(UpdateUploadSettingsAction $action, IAdminSettingService $service): void
    {
        $this->authorize('update', $service->getOrCreate());

        try {
            $this->validate($this->uploadValidationRules(), $this->validationMessages(), $this->validationAttributes());
        } catch (ValidationException $e) {
            $this->notifyValidationFailure($e);
            throw $e;
        }

        try {
            $dto = UpdateUploadSettingsDTO::fromArray($this->formUpload);
            $action->execute($dto);
            $this->formUpload['allowed_file_types'] = $dto->allowedFileTypes;
            $this->notifySaved('File upload limits');
        } catch (Throwable $e) {
            $this->notifySaveFailed($e);
        }
    }

    public function saveNotifications(UpdateNotificationSettingsAction $action, IAdminSettingService $service): void
    {
        $this->authorize('update', $service->getOrCreate());

        try {
            $this->validate($this->notificationsValidationRules(), $this->validationMessages(), $this->validationAttributes());
        } catch (ValidationException $e) {
            $this->notifyValidationFailure($e);
            throw $e;
        }

        try {
            $action->execute(UpdateNotificationSettingsDTO::fromArray($this->formNotifications));
            $this->notifySaved('Notifications');
        } catch (Throwable $e) {
            $this->notifySaveFailed($e);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function generalValidationRules(): array
    {
        return [
            'formGeneral.system_name' => ['required', 'string', 'min:1', 'max:'.self::SYSTEM_NAME_MAX_LENGTH],
            'formGeneral.time_zone' => ['required', 'string', 'timezone'],
            'formGeneral.session_timeout' => ['required', 'integer', 'min:'.self::SESSION_TIMEOUT_MIN_MINUTES, 'max:'.self::SESSION_TIMEOUT_MAX_MINUTES],
            'formGeneral.maintenance_mode' => ['boolean'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function brandingValidationRules(): array
    {
        return [
            'formBranding.primary_color' => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'formBranding.email_signature' => ['required', 'string', 'min:1', 'max:'.self::EMAIL_SIGNATURE_MAX_LENGTH],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function uploadValidationRules(): array
    {
        return [
            'formUpload.max_upload_size' => ['required', 'integer', 'min:1', 'max:1024'],
            'formUpload.allowed_file_types' => ['required', 'array', 'min:1'],
            'formUpload.allowed_file_types.*' => ['string', Rule::in(UploadAllowedExtensions::extensions())],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function notificationsValidationRules(): array
    {
        return [
            'formNotifications.payment_reminder' => ['boolean'],
            'formNotifications.expiry_reminders' => ['boolean'],
        ];
    }

    private function notifySaved(string $section): void
    {
        Notification::make()
            ->title($section.' saved successfully')
            ->success()
            ->send();
    }

    private function notifyValidationFailure(ValidationException $e): void
    {
        $messages = collect($e->errors())
            ->flatten()
            ->take(4)
            ->implode("\n");

        Notification::make()
            ->title('Please fix the invalid fields')
            ->body($messages !== '' ? $messages : null)
            ->danger()
            ->send();
    }

    private function notifySaveFailed(Throwable $e): void
    {
        Log::error('Admin settings save failed', ['exception' => $e]);

        Notification::make()
            ->title('Save failed')
            ->body('Something went wrong while saving. Please try again.')
            ->danger()
            ->send();
    }
}
