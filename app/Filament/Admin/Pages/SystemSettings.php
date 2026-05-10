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
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Validation\ValidationException;
use UnitEnum;

class SystemSettings extends Page
{
    protected static ?string $slug = 'settings';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static string|UnitEnum|null $navigationGroup = 'CONFIGURATION';

    protected string $view = 'filament.admin.pages.settings';

    protected static ?string $navigationLabel = 'Settings';

    protected static ?string $title = 'Settings';

    protected ?string $subheading = 'Organization-wide preferences and integration options.';

    protected static ?int $navigationSort = 40;

    /** @var array{system_name: string, time_zone: string, session_timeout: int, maintenance_mode: bool} */
    public array $formGeneral = [
        'system_name' => '',
        'time_zone' => 'UTC',
        'session_timeout' => 30,
        'maintenance_mode' => false,
    ];

    /** @var array{primary_color: string, email_signature: ?string} */
    public array $formBranding = [
        'primary_color' => '#3e6ab3',
        'email_signature' => '',
    ];

    /** @var array{max_upload_size: int, allowed_file_types: string} */
    public array $formUpload = [
        'max_upload_size' => 20,
        'allowed_file_types' => '',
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
        $this->formUpload = [
            'max_upload_size' => (int) $row->max_upload_size,
            'allowed_file_types' => implode(', ', $allowed),
        ];

        $this->formNotifications = [
            'payment_reminder' => (bool) $row->payment_reminder,
            'expiry_reminders' => (bool) $row->expiry_reminders,
        ];
    }

    public function saveGeneral(UpdateGeneralSettingsAction $action, IAdminSettingService $service): void
    {
        $this->authorize('update', $service->getOrCreate());

        try {
            $this->validate([
                'formGeneral.system_name' => ['required', 'string', 'min:2', 'max:120'],
                'formGeneral.time_zone' => ['required', 'string', 'timezone'],
                'formGeneral.session_timeout' => ['required', 'integer', 'min:5', 'max:1440'],
                'formGeneral.maintenance_mode' => ['boolean'],
            ], attributes: [
                'formGeneral.system_name' => 'system name',
                'formGeneral.time_zone' => 'time zone',
                'formGeneral.session_timeout' => 'session timeout',
                'formGeneral.maintenance_mode' => 'maintenance mode',
            ]);
        } catch (ValidationException $e) {
            $this->notifyValidationFailure($e);
            throw $e;
        }

        $action->execute(UpdateGeneralSettingsDTO::fromArray($this->formGeneral));

        $this->notifySaved('General settings');
    }

    public function saveBranding(UpdateBrandingSettingsAction $action, IAdminSettingService $service): void
    {
        $this->authorize('update', $service->getOrCreate());

        try {
            $this->validate([
                'formBranding.primary_color' => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
                'formBranding.email_signature' => ['nullable', 'string', 'max:1000'],
            ], messages: [
                'formBranding.primary_color.regex' => 'The primary color must be a 6-digit hex code (e.g. #3e6ab3).',
            ], attributes: [
                'formBranding.primary_color' => 'primary color',
                'formBranding.email_signature' => 'email signature',
            ]);
        } catch (ValidationException $e) {
            $this->notifyValidationFailure($e);
            throw $e;
        }

        $action->execute(UpdateBrandingSettingsDTO::fromArray($this->formBranding));

        $this->notifySaved('Branding');
    }

    public function saveUpload(UpdateUploadSettingsAction $action, IAdminSettingService $service): void
    {
        $this->authorize('update', $service->getOrCreate());

        try {
            $this->validate([
                'formUpload.max_upload_size' => ['required', 'integer', 'min:1', 'max:1024'],
                'formUpload.allowed_file_types' => ['required', 'string', 'max:500'],
            ], attributes: [
                'formUpload.max_upload_size' => 'max upload size',
                'formUpload.allowed_file_types' => 'allowed file types',
            ]);
        } catch (ValidationException $e) {
            $this->notifyValidationFailure($e);
            throw $e;
        }

        $dto = UpdateUploadSettingsDTO::fromArray($this->formUpload);

        if ($dto->allowedFileTypes === []) {
            Notification::make()
                ->title('Allowed file types cannot be empty after parsing.')
                ->danger()
                ->send();

            return;
        }

        $action->execute($dto);

        $this->formUpload['allowed_file_types'] = implode(', ', $dto->allowedFileTypes);

        $this->notifySaved('File upload limits');
    }

    public function saveNotifications(UpdateNotificationSettingsAction $action, IAdminSettingService $service): void
    {
        $this->authorize('update', $service->getOrCreate());

        try {
            $this->validate([
                'formNotifications.payment_reminder' => ['boolean'],
                'formNotifications.expiry_reminders' => ['boolean'],
            ], attributes: [
                'formNotifications.payment_reminder' => 'payment reminders',
                'formNotifications.expiry_reminders' => 'expiry reminders',
            ]);
        } catch (ValidationException $e) {
            $this->notifyValidationFailure($e);
            throw $e;
        }

        $action->execute(UpdateNotificationSettingsDTO::fromArray($this->formNotifications));

        $this->notifySaved('Notifications');
    }

    private function notifySaved(string $section): void
    {
        Notification::make()
            ->title($section.' saved')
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
            ->title('Please fix the highlighted fields')
            ->body($messages !== '' ? $messages : null)
            ->danger()
            ->send();
    }
}
