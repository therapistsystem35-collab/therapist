<?php

declare(strict_types=1);

namespace App\Filament\Physio\Pages;

use App\Domains\Storage\Services\StorageService;
use App\Domains\Subscriptions\Services\FeatureAccessService;
use App\Domains\Therapists\Devices\Services\DeviceSessionService;
use App\Filament\Physio\Concerns\InteractsWithPhysioSettingsSupport;
use App\Filament\Physio\Concerns\ManagesPhysioSettingsLocations;
use App\Filament\Physio\Concerns\ManagesPhysioSettingsProfile;
use App\Filament\Physio\Concerns\ManagesPhysioSettingsReminders;
use App\Filament\Physio\Concerns\ManagesPhysioSettingsSecurity;
use App\Filament\Physio\Concerns\RequiresActiveTherapistSubscription;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Auth;

class Settings extends Page
{
    use InteractsWithPhysioSettingsSupport;
    use ManagesPhysioSettingsLocations;
    use ManagesPhysioSettingsProfile;
    use ManagesPhysioSettingsReminders;
    use ManagesPhysioSettingsSecurity;
    use RequiresActiveTherapistSubscription;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?string $navigationLabel = 'Settings';

    protected static ?int $navigationSort = 920;

    protected static string|\UnitEnum|null $navigationGroup = 'Account';

    protected string $view = 'filament.physio.pages.settings';

    public string $activeTab = 'profile';

    public function boot(
        StorageService $storageService,
        DeviceSessionService $deviceSessionService,
        FeatureAccessService $featureAccessService,
    ): void {
        $this->storageService = $storageService;
        $this->deviceSessionService = $deviceSessionService;
        $this->featureAccessService = $featureAccessService;
    }

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $this->activeTab = $this->settingsTabFromSection(request()->query('section'));
        $this->mountPhysioSettingsProfile();
        $this->mountPhysioSettingsSecurity();
        $this->mountPhysioSettingsLocations();
        $this->mountPhysioSettingsReminders();
    }

    public function getTitle(): string
    {
        return 'Settings';
    }

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    public function getSubheading(): ?string
    {
        return null;
    }

    public function updated(string $propertyName): void
    {
        if ($this->handleProfilePropertyUpdated($propertyName)) {
            return;
        }

        if ($this->handleSecurityPropertyUpdated($propertyName)) {
            return;
        }

        if ($this->handleLocationPropertyUpdated($propertyName)) {
            return;
        }

        $this->handleReminderPropertyUpdated($propertyName);
    }

    private function settingsTabFromSection(mixed $section): string
    {
        return match ($section) {
            'account', 'profile' => 'profile',
            'security' => 'security',
            'appointment' => 'appointment',
            default => 'profile',
        };
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        if (! app()->runningUnitTests()) {
            return array_merge(parent::getViewData(), [
                'appointmentRemindersEnabled' => $this->appointmentRemindersEnabled(),
            ]);
        }

        return array_merge(
            parent::getViewData(),
            $this->getProfileViewData(),
            $this->getLocationsViewData(),
            $this->getRemindersViewData(),
        );
    }

    protected static function accessibleWhenSubscriptionLocked(): bool
    {
        return true;
    }
}
