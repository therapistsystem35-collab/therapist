<?php

declare(strict_types=1);

namespace App\Filament\Physio\Concerns;

use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Interface\Services\IAppointmentClock;
use App\Domains\Appointments\Repositories\AppointmentRepository;
use App\Domains\Appointments\Support\LevantineArabicDate;
use App\Domains\Appointments\Support\TherapistTimezone;
use App\Domains\Automation\Support\WhatsAppProvider;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use App\Domains\Subscriptions\Services\FeatureAccessService;
use App\Domains\Therapists\Actions\UpdateTherapistReminderDisplayNameAction;
use App\Domains\Therapists\Actions\UpdateTherapistReminderSettingsAction;
use App\Domains\Therapists\Actions\UpdateTherapistReminderTimingAction;
use App\Domains\Therapists\DTO\TherapistLocationData;
use App\Domains\Therapists\DTO\UpdateTherapistReminderDisplayNameData;
use App\Domains\Therapists\DTO\UpdateTherapistReminderSettingsData;
use App\Domains\Therapists\DTO\UpdateTherapistReminderTimingData;
use App\Domains\Therapists\Enums\ReminderMode;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Presenters\TherapistProfilePresenter;
use App\Domains\Therapists\Requests\TherapistLocationRules;
use App\Domains\Therapists\Requests\TherapistReminderSettingsRules;
use App\Domains\Therapists\Services\TherapistLocationService;
use App\Domains\Users\Models\User;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;
use Throwable;

trait ManagesPhysioSettingsReminders
{
    public ?int $previewLocationId = null;

    /** @var array{name: string, address: string, phone: string, maps_url: string} */
    public array $formPreviewLocation = [
        'name' => '',
        'address' => '',
        'phone' => '',
        'maps_url' => '',
    ];

    public string $formReminderDisplayName = '';

    public string $previewReminderLocationLine = '';

    public string $previewReminderPhoneLine = '';

    public string $previewReminderTherapistName = '';

    public string $formReminderMode = 'relative';

    public string $formReminderTime = '';

    protected FeatureAccessService $featureAccessService;

    protected function mountPhysioSettingsReminders(): void
    {
        if ($this->appointmentRemindersEnabled()) {
            $this->syncPreviewLocationFormFromSelected();
            $this->syncReminderDisplayNameForm();
            $this->syncReminderTimingForm();
        }
    }

    /**
     * Live validation / sync for reminder-tab properties.
     * Host `updated()` should call this and stop when it returns true.
     */
    protected function handleReminderPropertyUpdated(string $propertyName): bool
    {
        if ($propertyName === 'previewLocationId') {
            $this->syncPreviewLocationFormFromSelected();

            return true;
        }

        if (str_starts_with($propertyName, 'formPreviewLocation.')) {
            try {
                $this->validateOnly(
                    $propertyName,
                    $this->previewLocationRules(),
                    $this->reminderMessages(),
                    $this->reminderValidationAttributes(),
                );
            } catch (ValidationException) {
                // Field-level errors only.
            }

            return true;
        }

        if ($propertyName === 'formReminderDisplayName') {
            try {
                $this->validateOnly(
                    $propertyName,
                    $this->reminderDisplayNameRules(),
                    $this->reminderMessages(),
                    $this->reminderValidationAttributes(),
                );
            } catch (ValidationException) {
                // Field-level errors only.
            }

            return true;
        }

        if ($propertyName === 'formReminderMode' || $propertyName === 'formReminderTime') {
            try {
                $this->validateOnly(
                    $propertyName,
                    $this->reminderTimingRules(),
                    $this->reminderMessages(),
                    $this->reminderValidationAttributes(),
                );
            } catch (ValidationException) {
                // Field-level errors only.
            }

            return true;
        }

        return false;
    }

    /**
     * The profile tab saved a new practice zone: re-render so the fixed-time
     * hint and preview date read it.
     */
    #[On('physio-settings-timezone-updated')]
    public function onPhysioSettingsTimezoneUpdated(): void
    {
        $this->refreshTherapistProfileRelations();
    }

    #[On('physio-settings-locations-updated')]
    public function onPhysioSettingsLocationsUpdated(?int $previewLocationId = null, ?int $deletedLocationId = null): void
    {
        if ($deletedLocationId !== null && $this->previewLocationId === $deletedLocationId) {
            $this->previewLocationId = null;
        }

        if ($previewLocationId !== null) {
            $this->previewLocationId = $previewLocationId;
        }

        $this->refreshTherapistProfileRelations();
        $this->syncPreviewLocationFormFromSelected();
    }

    public function appointmentRemindersEnabled(): bool
    {
        $userId = Auth::id();

        if ($userId === null) {
            return false;
        }

        return $this->featureAccessService->hasAutomation((int) $userId);
    }

    public function selectReminderMode(string $mode): void
    {
        abort_unless($this->appointmentRemindersEnabled(), 403);

        if (ReminderMode::tryFrom($mode) === null || $mode === $this->formReminderMode) {
            return;
        }

        $this->formReminderMode = $mode;

        try {
            $this->validateOnly(
                'formReminderMode',
                $this->reminderTimingRules(),
                $this->reminderMessages(),
                $this->reminderValidationAttributes(),
            );
        } catch (ValidationException) {
            // Field-level errors only.
        }
    }

    public function savePreviewLocationDetails(TherapistLocationService $action): void
    {
        abort_unless($this->appointmentRemindersEnabled(), 403);

        $location = $this->selectedPreviewLocation();

        if ($location === null) {
            $this->notifyReminderLocationNotFound();

            return;
        }

        $this->authorize('update', $location);

        try {
            $this->validate($this->previewLocationRules(), $this->reminderMessages(), $this->reminderValidationAttributes());
        } catch (ValidationException $e) {
            $this->notifySettingsValidationFailure($e);
            throw $e;
        }

        try {
            $action->update($location, new TherapistLocationData(
                name: (string) $location->name,
                address: $this->formPreviewLocation['address'] !== '' ? (string) $this->formPreviewLocation['address'] : null,
                phone: $this->formPreviewLocation['phone'] !== '' ? (string) $this->formPreviewLocation['phone'] : null,
                isDefault: (bool) $location->is_default,
                mapsUrl: $this->formPreviewLocation['maps_url'] !== '' ? (string) $this->formPreviewLocation['maps_url'] : null,
                // This tab edits address, phone and link only. Carry the saved
                // pin through untouched so a preview save never clears it.
                latitude: $location->latitude !== null ? (string) $location->latitude : null,
                longitude: $location->longitude !== null ? (string) $location->longitude : null,
            ));

            $this->refreshTherapistProfileRelations();
            $this->syncPreviewLocationFormFromSelected();
            $this->dispatch('physio-settings-locations-updated', previewLocationId: $this->previewLocationId);

            Notification::make()
                ->title('Preview location saved')
                ->body('The location card and reminder preview now use the updated details.')
                ->success()
                ->send();
        } catch (Throwable $e) {
            report($e);
            Log::error('Physio settings preview location save failed', ['exception' => $e]);
            $this->notifyReminderLocationSaveFailed();
        }
    }

    public function saveReminderDisplayName(UpdateTherapistReminderDisplayNameAction $action): void
    {
        abort_unless($this->appointmentRemindersEnabled(), 403);

        /** @var User $user */
        $user = Auth::user();

        if ($user->therapistProfile === null) {
            return;
        }

        $this->authorize('update', $user->therapistProfile);

        try {
            $this->validate($this->reminderDisplayNameRules(), $this->reminderMessages(), $this->reminderValidationAttributes());
        } catch (ValidationException $e) {
            $this->notifySettingsValidationFailure($e);
            throw $e;
        }

        try {
            $action->execute(new UpdateTherapistReminderDisplayNameData(
                therapistUserId: (int) $user->id,
                reminderDisplayName: $this->formReminderDisplayName,
            ));

            $this->refreshTherapistProfileRelations();
            $this->syncReminderDisplayNameForm();

            Notification::make()
                ->title('Reminder name saved')
                ->body('WhatsApp reminders will use this name unless you clear the override.')
                ->success()
                ->send();
        } catch (Throwable $e) {
            report($e);
            Log::error('Physio settings reminder display name save failed', ['exception' => $e]);

            Notification::make()
                ->title('Reminder name save failed')
                ->body('Something went wrong. Please try again.')
                ->danger()
                ->send();
        }
    }

    public function saveReminderTiming(UpdateTherapistReminderTimingAction $action): void
    {
        abort_unless($this->appointmentRemindersEnabled(), 403);

        /** @var User $user */
        $user = Auth::user();

        if ($user->therapistProfile === null) {
            return;
        }

        $this->authorize('update', $user->therapistProfile);

        try {
            $this->validate($this->reminderTimingRules(), $this->reminderMessages(), $this->reminderValidationAttributes());
        } catch (ValidationException $e) {
            $this->notifySettingsValidationFailure($e);
            throw $e;
        }

        $mode = ReminderMode::tryFrom($this->formReminderMode);

        if ($mode === null) {
            throw ValidationException::withMessages([
                'formReminderMode' => 'Select a valid reminder mode.',
            ]);
        }

        try {
            $profile = $action->execute(new UpdateTherapistReminderTimingData(
                therapistUserId: (int) $user->id,
                reminderMode: $mode,
                reminderTime: $this->formReminderTime !== '' ? $this->formReminderTime : null,
            ));

            $this->refreshTherapistProfileRelations();
            $this->syncReminderTimingFormFromProfile($profile);

            Notification::make()
                ->title('Reminder timing saved')
                ->body('Upcoming unsent reminders were updated to match this schedule.')
                ->success()
                ->send();
        } catch (Throwable $e) {
            report($e);
            Log::error('Physio settings reminder timing save failed', ['exception' => $e]);

            Notification::make()
                ->title('Reminder timing save failed')
                ->body('Something went wrong. Please try again.')
                ->danger()
                ->send();
        }
    }

    public function saveReminderSettings(
        UpdateTherapistReminderSettingsAction $action,
    ): void {
        abort_unless($this->appointmentRemindersEnabled(), 403);

        /** @var User $user */
        $user = Auth::user();

        if ($user->therapistProfile === null) {
            return;
        }

        $this->authorize('update', $user->therapistProfile);

        try {
            $this->validate(
                $this->reminderSettingsRules(),
                $this->reminderMessages(),
                $this->reminderValidationAttributes(),
            );
        } catch (ValidationException $e) {
            $this->notifySettingsValidationFailure($e);
            throw $e;
        }

        $mode = ReminderMode::tryFrom($this->formReminderMode);

        if ($mode === null) {
            throw ValidationException::withMessages([
                'formReminderMode' => 'Select a valid reminder mode.',
            ]);
        }

        $includeTiming = $this->reminderSaveIncludesTiming($user->therapistProfile, $mode);

        try {
            $profile = $action->execute(new UpdateTherapistReminderSettingsData(
                therapistUserId: (int) $user->id,
                reminderDisplayName: $this->formReminderDisplayName,
                reminderMode: $includeTiming ? $mode : null,
                reminderTime: $includeTiming && $this->formReminderTime !== '' ? $this->formReminderTime : null,
            ));

            $this->refreshTherapistProfileRelations();
            $this->syncReminderDisplayNameForm();
            $this->syncReminderTimingFormFromProfile($profile);

            Notification::make()
                ->title('Reminder settings saved')
                ->body('Your name and send time now apply to upcoming unsent WhatsApp reminders.')
                ->success()
                ->send();
        } catch (Throwable $e) {
            report($e);
            Log::error('Physio settings reminder settings save failed', ['exception' => $e]);

            Notification::make()
                ->title('Reminder settings save failed')
                ->body('Something went wrong. Please try again.')
                ->danger()
                ->send();
        }
    }

    /**
     * Timing is part of the save when it changed, or when nothing changed at
     * all: a plain re-save is how a therapist retries a failed re-arm. A save
     * that only changes the display name leaves timing out, so it triggers no
     * re-arm and the audit trail does not attribute one to it.
     */
    private function reminderSaveIncludesTiming(TherapistProfile $profile, ReminderMode $mode): bool
    {
        $savedMode = $profile->reminder_mode instanceof ReminderMode
            ? $profile->reminder_mode
            : ReminderMode::Relative;
        $savedTime = $this->formatReminderTimeForForm(
            is_string($profile->reminder_time) ? $profile->reminder_time : null,
        );

        $timingChanged = $savedMode !== $mode || $savedTime !== trim($this->formReminderTime);
        $nameChanged = trim($this->formReminderDisplayName) !== $profile->reminderDisplayName();

        return $timingChanged || ! $nameChanged;
    }

    public function reminderTherapistNameForUi(): string
    {
        return $this->resolvedReminderTherapistNameForUi();
    }

    public function upcomingScheduledAppointmentCount(): int
    {
        $userId = (int) (Auth::id() ?? 0);

        if ($userId === 0) {
            return 0;
        }

        $today = app(IAppointmentClock::class)->todayFor($userId);

        return app(AppointmentRepository::class)->countForRange(
            therapistId: $userId,
            start: $today->toDateString(),
            end: $today->addYears(10)->toDateString(),
            status: AppointmentStatus::Scheduled->value,
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function getRemindersViewData(): array
    {
        $locations = $this->reminderCurrentLocations();
        $defaultLocation = $locations->firstWhere('is_default', true);
        $previewLocation = $this->selectedPreviewLocation();

        $practiceTimezone = app(IAppointmentClock::class)->practiceZone((int) (Auth::id() ?? 0));
        $previewSampleStart = now($practiceTimezone)->addDay()->setTime(14, 30);

        return [
            'practiceTimezoneLabel' => TherapistTimezone::label($practiceTimezone),
            'locations' => $locations,
            'defaultLocation' => $defaultLocation,
            'previewLocation' => $previewLocation,
            'previewSampleAppointmentDate' => $previewSampleStart->format('M j, Y'),
            'previewSampleAppointmentTime' => $previewSampleStart->format('g:i A'),
            'previewSampleAppointmentDateAr' => LevantineArabicDate::date($previewSampleStart),
            'previewSampleAppointmentTimeAr' => LevantineArabicDate::time($previewSampleStart),
            // The preview shows the message the bound provider sends (Twilio until the Meta cutover).
            'metaReminderPreview' => WhatsAppProvider::isMeta(),
            'reminderTherapistName' => $this->reminderTherapistName(),
            'appointmentRemindersEnabled' => $this->appointmentRemindersEnabled(),
            'upcomingScheduledAppointmentCount' => $this->upcomingScheduledAppointmentCount(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function previewLocationRules(): array
    {
        return TherapistLocationRules::previewLocationRules();
    }

    /**
     * @return array<string, mixed>
     */
    private function reminderDisplayNameRules(): array
    {
        return TherapistReminderSettingsRules::displayNameRules();
    }

    /**
     * @return array<string, mixed>
     */
    private function reminderTimingRules(): array
    {
        return TherapistReminderSettingsRules::timingRules();
    }

    /**
     * @return array<string, mixed>
     */
    private function reminderSettingsRules(): array
    {
        return TherapistReminderSettingsRules::settingsRules();
    }

    /**
     * @return array<string, string>
     */
    private function reminderMessages(): array
    {
        return TherapistReminderSettingsRules::messages();
    }

    /**
     * @return array<string, string>
     */
    private function reminderValidationAttributes(): array
    {
        return [
            'formPreviewLocation.address' => 'preview location',
            'formPreviewLocation.phone' => 'preview phone',
            'formPreviewLocation.maps_url' => 'preview Google Maps link',
            'formReminderDisplayName' => 'reminder display name',
            'formReminderMode' => 'reminder mode',
            'formReminderTime' => 'reminder time',
        ];
    }

    private function selectedPreviewLocation(): ?TherapistLocation
    {
        $locations = $this->reminderCurrentLocations();

        if ($locations->isEmpty()) {
            return null;
        }

        $location = $this->previewLocationId !== null
            ? $locations->firstWhere('id', $this->previewLocationId)
            : $locations->firstWhere('is_default', true);

        return $location ?? $locations->first();
    }

    protected function syncPreviewLocationFormFromSelected(): void
    {
        $location = $this->selectedPreviewLocation();

        if ($location === null) {
            $this->previewLocationId = null;
            $this->formPreviewLocation = [
                'name' => '',
                'address' => '',
                'phone' => '',
                'maps_url' => '',
            ];
            $this->previewReminderLocationLine = '';
            $this->previewReminderPhoneLine = '';

            return;
        }

        $this->previewLocationId = (int) $location->id;
        $this->formPreviewLocation = [
            'name' => (string) $location->name,
            'address' => (string) ($location->address ?? ''),
            'phone' => (string) ($location->phone ?? ''),
            'maps_url' => (string) ($location->maps_url ?? ''),
        ];
        $this->previewReminderLocationLine = $this->formatReminderLocationLineForPreview($location);
        $this->previewReminderPhoneLine = $this->formatReminderPhoneLineForPreview($location);
    }

    /**
     * Twilio: "address — map URL", as the Content Template sends it. Meta: the address text only;
     * the map link is the message's map button.
     */
    private function formatReminderLocationLineForPreview(TherapistLocation $location): string
    {
        if (WhatsAppProvider::isMeta()) {
            $address = trim((string) ($location->address ?? ''));

            return $address !== '' ? $address : 'Not set';
        }

        $line = $location->formattedReminderLocationLine();

        return $line === 'Clinic location' ? 'Not set' : $line;
    }

    /**
     * Meta follows the message order: the location phone, then the therapist's own phone.
     */
    private function formatReminderPhoneLineForPreview(TherapistLocation $location): string
    {
        $phone = trim((string) ($location->phone ?? ''));

        if ($phone === '' && WhatsAppProvider::isMeta()) {
            $phone = trim((string) (Auth::user()?->phone ?? ''));
        }

        if ($phone === '') {
            return 'Not set';
        }

        return app(PhoneDisplayFormatter::class)->format($phone);
    }

    private function syncReminderDisplayNameForm(): void
    {
        /** @var User|null $user */
        $user = Auth::user();
        $profile = $user?->therapistProfile;

        if ($profile === null) {
            $this->formReminderDisplayName = '';
            $this->previewReminderTherapistName = 'Therapist';

            return;
        }

        $profile->loadMissing('user');
        $this->formReminderDisplayName = $profile->reminderDisplayName() ?? '';
        $this->previewReminderTherapistName = $this->resolvedReminderTherapistNameForUi();
    }

    private function resolvedReminderTherapistNameForUi(): string
    {
        /** @var User|null $user */
        $user = Auth::user();
        $profile = $user?->therapistProfile;

        return TherapistProfilePresenter::reminderDisplayName($profile, $user);
    }

    private function syncReminderTimingForm(): void
    {
        /** @var User|null $user */
        $user = Auth::user();
        $profile = $user?->therapistProfile;

        if ($profile === null) {
            $this->formReminderMode = ReminderMode::Relative->value;
            $this->formReminderTime = '';

            return;
        }

        $this->syncReminderTimingFormFromProfile($profile);
    }

    private function syncReminderTimingFormFromProfile(TherapistProfile $profile): void
    {
        $mode = $profile->reminder_mode instanceof ReminderMode
            ? $profile->reminder_mode
            : ReminderMode::Relative;

        $this->formReminderMode = $mode->value;
        $this->formReminderTime = $this->formatReminderTimeForForm(
            is_string($profile->reminder_time) ? $profile->reminder_time : null,
        );
    }

    private function formatReminderTimeForForm(?string $time): string
    {
        $trimmed = trim((string) ($time ?? ''));

        if ($trimmed === '') {
            return '';
        }

        if (preg_match('/^(\d{2}:\d{2})/', $trimmed, $matches) === 1) {
            return $matches[1];
        }

        return $trimmed;
    }

    private function reminderTherapistName(): string
    {
        $trimmed = trim($this->formReminderDisplayName);

        if ($trimmed !== '') {
            return $trimmed;
        }

        $profile = Auth::user()?->therapistProfile;

        if ($profile !== null) {
            $profile->loadMissing('user');

            return TherapistProfilePresenter::reminderDisplayName($profile, Auth::user());
        }

        $name = trim(Auth::user()?->fullName() ?? '');

        return $name !== '' ? $name : 'Therapist';
    }

    /**
     * @return Collection<int, TherapistLocation>
     */
    private function reminderCurrentLocations(): Collection
    {
        /** @var User|null $user */
        $user = Auth::user();

        if ($user === null) {
            return collect();
        }

        $user->load('therapistProfile.locations');

        return app(TherapistLocationService::class)
            ->locationsForTherapistUser($user)
            ->sortByDesc('is_default')
            ->values();
    }

    private function notifyReminderLocationNotFound(): void
    {
        Notification::make()
            ->title('Location not found')
            ->body('That location is no longer available for this account.')
            ->danger()
            ->send();
    }

    private function notifyReminderLocationSaveFailed(): void
    {
        Notification::make()
            ->title('Location save failed')
            ->body('Something went wrong while saving this appointment location. Please try again.')
            ->danger()
            ->send();
    }
}
