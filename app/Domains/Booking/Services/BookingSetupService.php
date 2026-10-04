<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Booking\Interface\IBookingSettingsRepository;
use App\Domains\Booking\Interface\ILocationSettingsRepository;
use App\Domains\Booking\Interface\IWorkingHoursRepository;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Users\Models\User;

/**
 * First access and readiness for the Booking tab.
 */
final class BookingSetupService
{
    public function __construct(
        private readonly IBookingSettingsRepository $settings,
        private readonly ILocationSettingsRepository $locations,
        private readonly IWorkingHoursRepository $hours,
        private readonly BookingSlugService $slugs,
    ) {}

    /**
     * Returns the therapist's settings, creating them lazily with the spec
     * defaults. On the very first access every current location starts offered
     * (spec 5.1 default "all non deleted locations"). Locations added later get a
     * row that is not offered, so a new clinic never becomes bookable by itself.
     */
    public function bootstrap(User $therapist): BookingSettings
    {
        $existing = $this->settings->findForTherapist($therapist->id);
        $isFirstAccess = $existing === null;

        $settings = $existing ?? $this->settings->getOrCreate($therapist->id, $this->slugs->generateCode());

        $known = $this->locations->settingsByLocation($therapist->id);

        foreach ($this->locations->ownedLocations($therapist->id) as $location) {
            if (! $known->has($location->id)) {
                $this->locations->createIfMissing($therapist->id, $location->id, $isFirstAccess, 1);
            }
        }

        return $settings;
    }

    /**
     * How many locations are saved as offered online, and the names of those without weekly hours.
     *
     * @return array{offered: int, missing: list<string>}
     */
    public function readiness(User $therapist): array
    {
        $owned = $this->locations->ownedLocations($therapist->id)->keyBy('id');
        $settingsByLocation = $this->locations->settingsByLocation($therapist->id);

        $offered = $owned->filter(fn ($location): bool => (bool) ($settingsByLocation->get($location->id)?->offered));
        $withHours = $this->hours->locationIdsWithHours($therapist->id)->flip();

        return [
            'offered' => $offered->count(),
            'missing' => $offered->filter(fn ($location): bool => ! $withHours->has($location->id))->pluck('name')->values()->all(),
        ];
    }

    /**
     * Plain sentences describing what stops booking from being turned on.
     * Empty when it can be enabled (spec 5.4.1).
     *
     * @return list<string>
     */
    public function enablingProblems(User $therapist): array
    {
        $ready = $this->readiness($therapist);

        if ($ready['offered'] === 0) {
            return ['Offer at least one location online before turning booking on. Switch a location to "Offered online" under Where and when, then save.'];
        }

        if ($ready['missing'] !== []) {
            return ['Add weekly hours before turning booking on. These offered locations have none: '.implode(', ', $ready['missing']).'.'];
        }

        return [];
    }
}
