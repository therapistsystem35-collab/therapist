<?php

declare(strict_types=1);

namespace App\Filament\Physio\Pages;

use App\Domains\Subscriptions\Services\FeatureAccessService;
use App\Filament\Physio\Concerns\RequiresActiveTherapistSubscription;
use App\Http\Controllers\Spa\SpaController;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Auth;

class Settings extends Page
{
    use RequiresActiveTherapistSubscription;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?string $navigationLabel = 'Settings';

    protected static ?int $navigationSort = 920;

    protected static string|\UnitEnum|null $navigationGroup = 'Account';

    protected string $view = 'filament.physio.pages.settings';

    public string $activeTab = 'profile';

    protected FeatureAccessService $featureAccessService;

    public function boot(FeatureAccessService $featureAccessService): void
    {
        $this->featureAccessService = $featureAccessService;
    }

    public function mount(): void
    {
        if (
            config('theralink.react_preview')
            && SpaController::previewAllowsUser(request())
            && request()->is('physio-dashboard/settings')
        ) {
            $target = '/next/physio-dashboard/settings';
            $query = request()->getQueryString();
            $this->redirect($query === null || $query === '' ? $target : $target.'?'.$query, navigate: false);

            return;
        }

        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $this->activeTab = $this->settingsTabFromSection(request()->query('section'));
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

    private function settingsTabFromSection(mixed $section): string
    {
        return match ($section) {
            'account', 'profile' => 'profile',
            'security' => 'security',
            'reminders' => $this->appointmentRemindersEnabled() ? 'reminders' : 'practice',
            'appointment', 'practice', 'locations' => 'practice',
            'exercises' => 'exercises',
            'categories' => 'categories',
            // Hidden entirely behind the feature flag (spec 4): a direct link falls back to Profile.
            'booking' => $this->bookingTabEnabled() ? 'booking' : 'profile',
            default => 'profile',
        };
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return array_merge(parent::getViewData(), [
            'appointmentRemindersEnabled' => $this->appointmentRemindersEnabled(),
            'bookingTabEnabled' => $this->bookingTabEnabled(),
        ]);
    }

    private function bookingTabEnabled(): bool
    {
        return (bool) config('booking.enabled') && (bool) auth()->user()?->isPhysioTherapist();
    }

    private function appointmentRemindersEnabled(): bool
    {
        $userId = Auth::id();

        if ($userId === null) {
            return false;
        }

        return $this->featureAccessService->hasAutomation((int) $userId);
    }

    protected static function accessibleWhenSubscriptionLocked(): bool
    {
        return true;
    }
}
