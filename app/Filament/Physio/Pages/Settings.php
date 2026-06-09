<?php

declare(strict_types=1);

namespace App\Filament\Physio\Pages;

use App\Domains\Storage\Interface\Services\IStorageService;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use UnitEnum;

class Settings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?string $navigationLabel = 'Settings';

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.physio.pages.settings';

    /** @var array{full_name: string, email: string, phone: string} */
    public array $formProfile = [
        'full_name' => '',
        'email' => '',
        'phone' => '',
    ];

    /** @var array{clinic_name: string, clinic_address: string, clinic_phone: string, clinic_email: string} */
    public array $formClinic = [
        'clinic_name' => '',
        'clinic_address' => '',
        'clinic_phone' => '',
        'clinic_email' => '',
    ];

    /** @var array{session_duration: string, session_buffer: string, allow_overlap: bool} */
    public array $formAppointments = [
        'session_duration' => '45',
        'session_buffer' => '10',
        'allow_overlap' => false,
    ];

    /** @var array<string, array{enabled: bool, start: string, end: string}> */
    public array $formWorkingHours = [];

    /** @var array{appointment_added: bool, appointment_cancelled: bool, upcoming_sessions: bool} */
    public array $formNotifications = [
        'appointment_added' => true,
        'appointment_cancelled' => true,
        'upcoming_sessions' => true,
    ];

    /** @var array{current_password: string, new_password: string, confirm_password: string} */
    public array $formSecurity = [
        'current_password' => '',
        'new_password' => '',
        'confirm_password' => '',
    ];

    protected IStorageService $storageService;

    public function boot(IStorageService $storageService): void
    {
        $this->storageService = $storageService;
    }

    public function mount(): void
    {
        $this->formWorkingHours = $this->defaultWorkingHours();
    }

    public function getTitle(): string
    {
        return 'Settings';
    }

    public function getSubheading(): ?string
    {
        return null;
    }

    public function updated(string $propertyName): void
    {
        $prefixes = ['formProfile.', 'formClinic.', 'formAppointments.', 'formWorkingHours.', 'formNotifications.', 'formSecurity.'];

        foreach ($prefixes as $prefix) {
            if (str_starts_with($propertyName, $prefix)) {
                try {
                    $this->validateOnly($propertyName);
                } catch (\Illuminate\Validation\ValidationException) {
                    // Field-level errors only.
                }

                return;
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            ...$this->profileRules(),
            ...$this->clinicRules(),
            ...$this->appointmentsRules(),
            ...$this->notificationsRules(),
            ...$this->securityRules(),
        ];
    }

    public function saveProfile(): void
    {
        $this->validate($this->profileRules());
        $this->notifySectionSaved('Profile');
    }

    public function saveClinic(): void
    {
        $this->validate($this->clinicRules());
        $this->notifySectionSaved('Clinic information');
    }

    public function saveAppointments(): void
    {
        $this->validate($this->appointmentsRules());
        $this->notifySectionSaved('Appointment settings');
    }

    public function saveWorkingHours(): void
    {
        $this->notifySectionSaved('Working hours');
    }

    public function saveNotifications(): void
    {
        $this->validate($this->notificationsRules());
        $this->notifySectionSaved('Notification settings');
    }

    public function saveSecurity(): void
    {
        $this->validate($this->securityRules());
        $this->notifySectionSaved('Security');
    }

    /**
     * @return array<string, mixed>
     */
    private function profileRules(): array
    {
        return [
            'formProfile.full_name' => ['required', 'string', 'min:1', 'max:120'],
            'formProfile.email' => ['required', 'email:rfc,dns', 'max:255'],
            'formProfile.phone' => ['nullable', 'string', 'max:30'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function clinicRules(): array
    {
        return [
            'formClinic.clinic_name' => ['required', 'string', 'min:1', 'max:120'],
            'formClinic.clinic_address' => ['nullable', 'string', 'max:255'],
            'formClinic.clinic_phone' => ['nullable', 'string', 'max:30'],
            'formClinic.clinic_email' => ['nullable', 'email:rfc,dns', 'max:255'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function appointmentsRules(): array
    {
        return [
            'formAppointments.session_duration' => ['required', 'string', 'in:30,45,60'],
            'formAppointments.session_buffer' => ['required', 'string', 'in:5,10,15'],
            'formAppointments.allow_overlap' => ['boolean'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function notificationsRules(): array
    {
        return [
            'formNotifications.appointment_added' => ['boolean'],
            'formNotifications.appointment_cancelled' => ['boolean'],
            'formNotifications.upcoming_sessions' => ['boolean'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function securityRules(): array
    {
        return [
            'formSecurity.current_password' => ['required', 'string', 'min:8'],
            'formSecurity.new_password' => ['required', 'string', 'min:8'],
            'formSecurity.confirm_password' => ['required', 'string', 'same:formSecurity.new_password'],
        ];
    }

    /**
     * @return array<string, array{enabled: bool, start: string, end: string}>
     */
    private function defaultWorkingHours(): array
    {
        $days = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];

        $hours = [];
        foreach ($days as $day) {
            $hours[$day] = [
                'enabled' => ! in_array($day, ['saturday', 'sunday'], true),
                'start' => '09:00',
                'end' => '17:00',
            ];
        }

        return $hours;
    }

    private function notifySectionSaved(string $section): void
    {
        Notification::make()
            ->title($section.' saved')
            ->body('Backend persistence for therapist settings is coming soon.')
            ->success()
            ->send();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $therapistProfileId = auth()->user()->therapistProfile?->id;

        $storageStats = $therapistProfileId !== null
            ? $this->storageService->getStats($therapistProfileId)
            : null;

        return array_merge(parent::getViewData(), [
            'storageStats' => $storageStats,
        ]);
    }
}
