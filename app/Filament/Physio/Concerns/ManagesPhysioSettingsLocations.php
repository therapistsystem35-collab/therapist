<?php

declare(strict_types=1);

namespace App\Filament\Physio\Concerns;

use App\Domains\Patients\Support\PhoneDisplayFormatter;
use App\Domains\Subscriptions\Services\FeatureAccessService;
use App\Domains\Therapists\DTO\UpsertTherapistLocationData;
use App\Domains\Therapists\Exceptions\CannotDeleteDefaultLocationException;
use App\Domains\Therapists\Exceptions\CannotDeleteLastLocationException;
use App\Domains\Therapists\Exceptions\LocationHasFutureAppointmentsException;
use App\Domains\Therapists\Interface\Support\IGoogleMapsUrlParser;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Requests\TherapistLocationRules;
use App\Domains\Therapists\Services\TherapistLocationService;
use App\Domains\Users\Models\User;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Renderless;
use Throwable;

trait ManagesPhysioSettingsLocations
{
    public const LOCATION_FORM_EXAMPLE_ADDRESS = '123 Hamra Street, Beirut';

    public const LOCATION_FORM_EXAMPLE_PHONE = '+961 70 111 111';

    /** @var array{name: string, address: string, phone: string, maps_url: string, latitude: string, longitude: string, is_default: bool} */
    public array $formLocation = [
        'name' => '',
        'address' => '',
        'phone' => '',
        'maps_url' => '',
        'latitude' => '',
        'longitude' => '',
        'is_default' => false,
    ];

    public ?int $editingLocationId = null;

    protected function mountPhysioSettingsLocations(): void
    {
        // Location form starts empty; list is loaded via getLocationsViewData().
    }

    #[\Livewire\Attributes\On('physio-settings-locations-updated')]
    public function refreshLocationsListFromBroadcast(): void
    {
        $this->refreshTherapistProfileRelations();
    }

    /**
     * Live validation for location-tab properties.
     * Host `updated()` should call this and stop when it returns true.
     */
    protected function handleLocationPropertyUpdated(string $propertyName): bool
    {
        if (! str_starts_with($propertyName, 'formLocation.')) {
            return false;
        }

        try {
            $this->validateOnly(
                $propertyName,
                $this->locationRules(),
                $this->locationMessages(),
                $this->locationValidationAttributes(),
            );
        } catch (ValidationException) {
            // Field-level errors only.
        }

        return true;
    }

    protected function locationsAppointmentRemindersEnabled(): bool
    {
        $userId = Auth::id();

        if ($userId === null) {
            return false;
        }

        return app(FeatureAccessService::class)->hasAutomation((int) $userId);
    }

    /**
     * @param  array<string, mixed>  $clientLocation
     */
    public function saveLocationFromClient(?int $locationId, array $clientLocation): void
    {
        $this->editingLocationId = ($locationId !== null && $locationId > 0) ? $locationId : null;
        $this->formLocation = [
            'name' => trim((string) ($clientLocation['name'] ?? '')),
            'address' => (string) ($clientLocation['address'] ?? ''),
            'phone' => (string) ($clientLocation['phone'] ?? ''),
            'maps_url' => (string) ($clientLocation['maps_url'] ?? ''),
            'latitude' => trim((string) ($clientLocation['latitude'] ?? '')),
            'longitude' => trim((string) ($clientLocation['longitude'] ?? '')),
            'is_default' => (bool) ($clientLocation['is_default'] ?? false),
        ];
        $this->resetValidation();

        $this->saveLocation(
            app(TherapistLocationService::class),
        );
    }

    /**
     * Reads the pin out of a pasted Maps link so the form can show it before
     * saving. Short links are expanded server side, hence the rate limit.
     *
     * @return array{latitude: string, longitude: string}|null
     */
    #[Renderless]
    public function pinFromMapsUrl(string $url): ?array
    {
        $url = trim($url);

        if ($url === '' || mb_strlen($url) > 2048) {
            return null;
        }

        if (! RateLimiter::attempt('physio-location-maps-pin:'.Auth::id(), 30, fn (): bool => true, 60)) {
            return null;
        }

        $parsed = app(IGoogleMapsUrlParser::class)->parse($url);

        if (! $parsed->wasParsed || $parsed->latitude === null || $parsed->longitude === null) {
            return null;
        }

        return ['latitude' => $parsed->latitude, 'longitude' => $parsed->longitude];
    }

    public function saveLocation(
        TherapistLocationService $locationService,
    ): void {
        /** @var User $user */
        $user = Auth::user();
        $profile = $user->therapistProfile;

        if ($profile === null) {
            $this->notifyLocationSaveFailed();

            return;
        }

        $this->authorize('update', $profile);

        try {
            $this->validate($this->locationRules(), $this->locationMessages(), $this->locationValidationAttributes());
        } catch (ValidationException $e) {
            $this->notifySettingsValidationFailure($e);
            throw $e;
        }

        try {
            if ($this->editingLocationId !== null) {
                $location = $this->locationForCurrentTherapist($this->editingLocationId);

                if ($location === null) {
                    $this->notifyLocationNotFound();

                    return;
                }

                $this->authorize('update', $location);
            } else {
                $this->authorize('create', TherapistLocation::class);
            }

            $result = $locationService->upsert(new UpsertTherapistLocationData(
                therapistProfileId: (int) $profile->id,
                name: (string) $this->formLocation['name'],
                address: $this->formLocation['address'] !== '' ? (string) $this->formLocation['address'] : null,
                phone: $this->formLocation['phone'] !== '' ? (string) $this->formLocation['phone'] : null,
                isDefault: (bool) $this->formLocation['is_default'],
                mapsUrl: $this->formLocation['maps_url'] !== '' ? (string) $this->formLocation['maps_url'] : null,
                locationId: $this->editingLocationId,
                latitude: $this->formLocation['latitude'] !== '' ? (string) $this->formLocation['latitude'] : null,
                longitude: $this->formLocation['longitude'] !== '' ? (string) $this->formLocation['longitude'] : null,
            ));

            $this->resetLocationForm();
            $this->afterLocationsMutation(previewLocationId: (int) $result->location->id);

            $title = $result->wasCreated ? 'Location added' : 'Location updated';

            Notification::make()
                ->title($title)
                ->body($this->locationsAppointmentRemindersEnabled()
                    ? 'Appointment location details are ready for reminder previews.'
                    : 'This location is ready for clinic appointments.')
                ->success()
                ->send();

            $this->dispatch('close-physio-location-form-modal');
        } catch (Throwable $e) {
            report($e);
            Log::error('Physio settings location save failed', ['exception' => $e]);
            $this->notifyLocationSaveFailed();
        }
    }

    public function deleteLocation(int $locationId, TherapistLocationService $locationService): void
    {
        $location = $this->locationForCurrentTherapist($locationId);

        if ($location === null) {
            $this->notifyLocationNotFound();

            return;
        }

        $this->authorize('delete', $location);

        try {
            $locationService->delete($location);

            $this->afterLocationsMutation(deletedLocationId: $locationId);

            Notification::make()
                ->title('Location deleted')
                ->body('That location is no longer available for clinic appointments.')
                ->success()
                ->send();

            $this->dispatch('close-physio-location-delete-confirm-modal');
        } catch (CannotDeleteLastLocationException|CannotDeleteDefaultLocationException|LocationHasFutureAppointmentsException $e) {
            $this->notifyLocationDeleteBlocked($e);
        } catch (Throwable $e) {
            report($e);
            Log::error('Physio settings location delete failed', ['exception' => $e]);

            Notification::make()
                ->title('Location delete failed')
                ->body('Something went wrong while deleting this location. Please try again.')
                ->danger()
                ->send();
        }
    }

    public function setDefaultLocation(int $locationId, TherapistLocationService $locationService): void
    {
        $location = $this->locationForCurrentTherapist($locationId);

        if ($location === null) {
            $this->notifyLocationNotFound();

            return;
        }

        $this->authorize('update', $location);

        try {
            $locationService->setDefault($location);
            $this->afterLocationsMutation(previewLocationId: $locationId);

            Notification::make()
                ->title('Default location updated')
                ->body($this->locationsAppointmentRemindersEnabled()
                    ? 'New clinic appointments and previews now use this location first.'
                    : 'New clinic appointments now use this location first.')
                ->success()
                ->send();
        } catch (Throwable $e) {
            report($e);
            Log::error('Physio settings default location update failed', ['exception' => $e]);

            Notification::make()
                ->title('Default location update failed')
                ->body('Something went wrong while changing the default location. Please try again.')
                ->danger()
                ->send();
        }
    }

    public function resetLocationForm(): void
    {
        $this->resetValidation();
        $this->editingLocationId = null;
        $this->formLocation = [
            'name' => '',
            'address' => '',
            'phone' => '',
            'maps_url' => '',
            'latitude' => '',
            'longitude' => '',
            'is_default' => false,
        ];
    }

    public function reminderLocationLineForUi(TherapistLocation $location): string
    {
        $line = $location->formattedReminderLocationLine();

        return $line === 'Clinic location' ? 'Not set' : $line;
    }

    public function reminderPhoneLineForUi(TherapistLocation $location): string
    {
        $phone = trim((string) ($location->phone ?? ''));

        if ($phone === '') {
            return 'Not set';
        }

        return app(PhoneDisplayFormatter::class)->format($phone);
    }

    /**
     * Sync preview state (when present) and notify sibling islands after location mutations.
     */
    protected function afterLocationsMutation(?int $previewLocationId = null, ?int $deletedLocationId = null): void
    {
        $this->refreshTherapistProfileRelations();

        if (property_exists($this, 'previewLocationId')) {
            if ($deletedLocationId !== null && $this->previewLocationId === $deletedLocationId) {
                $this->previewLocationId = null;
            }
            if ($previewLocationId !== null) {
                $this->previewLocationId = $previewLocationId;
            }
            if (method_exists($this, 'syncPreviewLocationFormFromSelected')) {
                $this->syncPreviewLocationFormFromSelected();
            }
        }

        $this->dispatch('physio-settings-locations-updated', previewLocationId: $previewLocationId, deletedLocationId: $deletedLocationId);
    }

    /**
     * @return array<string, array{id: int, name: string, address: string, phone: string, maps_url: string, latitude: string, longitude: string, is_default: bool}>
     */
    protected function locationRowsByIdForView(): array
    {
        return $this->currentLocations()->mapWithKeys(static fn (TherapistLocation $location): array => [
            (string) $location->id => [
                'id' => (int) $location->id,
                'name' => (string) $location->name,
                'address' => (string) ($location->address ?? ''),
                'phone' => (string) ($location->phone ?? ''),
                'maps_url' => (string) ($location->maps_url ?? ''),
                'latitude' => (string) ($location->latitude ?? ''),
                'longitude' => (string) ($location->longitude ?? ''),
                'is_default' => (bool) $location->is_default,
            ],
        ])->all();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getLocationsViewData(): array
    {
        $locations = $this->currentLocations();

        return [
            'locations' => $locations,
            'locationRowsById' => $this->locationRowsByIdForView(),
            'locationFormExampleAddress' => self::LOCATION_FORM_EXAMPLE_ADDRESS,
            'locationFormExamplePhone' => self::LOCATION_FORM_EXAMPLE_PHONE,
            'appointmentRemindersEnabled' => $this->locationsAppointmentRemindersEnabled(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function locationRules(): array
    {
        return TherapistLocationRules::locationRules();
    }

    /**
     * @return array<string, string>
     */
    private function locationMessages(): array
    {
        return [];
    }

    /**
     * @return array<string, string>
     */
    private function locationValidationAttributes(): array
    {
        return [
            'formLocation.name' => 'location name',
            'formLocation.address' => 'location address',
            'formLocation.phone' => 'location phone',
            'formLocation.maps_url' => 'Google Maps link',
            'formLocation.latitude' => 'map pin latitude',
            'formLocation.longitude' => 'map pin longitude',
            'formLocation.is_default' => 'default location',
        ];
    }

    private function locationForCurrentTherapist(int $locationId): ?TherapistLocation
    {
        $location = app(TherapistLocationService::class)->find($locationId);
        $profileId = Auth::user()?->therapistProfile?->id;

        if ($location === null || $profileId === null || (int) $location->therapist_profile_id !== (int) $profileId) {
            return null;
        }

        return $location;
    }

    /**
     * @return Collection<int, TherapistLocation>
     */
    private function currentLocations(): Collection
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

    private function notifyLocationNotFound(): void
    {
        Notification::make()
            ->title('Location not found')
            ->body('That location is no longer available for this account.')
            ->danger()
            ->send();
    }

    private function notifyLocationSaveFailed(): void
    {
        Notification::make()
            ->title('Location save failed')
            ->body('Something went wrong while saving this appointment location. Please try again.')
            ->danger()
            ->send();
    }

    private function notifyLocationDeleteBlocked(Throwable $e): void
    {
        $body = match (true) {
            $e instanceof CannotDeleteLastLocationException => $this->locationsAppointmentRemindersEnabled()
                ? 'Keep at least one clinic location on file for appointment reminders.'
                : 'Keep at least one clinic location on file.',
            $e instanceof CannotDeleteDefaultLocationException => 'Make another location the default before deleting this one.',
            $e instanceof LocationHasFutureAppointmentsException => 'This location has future appointments. Move or cancel those appointments first.',
            default => $e->getMessage(),
        };

        Notification::make()
            ->title('Location cannot be deleted')
            ->body($body)
            ->danger()
            ->send();
    }
}
