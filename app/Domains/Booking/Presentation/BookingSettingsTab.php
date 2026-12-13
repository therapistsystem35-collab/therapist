<?php

declare(strict_types=1);

namespace App\Domains\Booking\Presentation;

use App\Domains\Booking\Models\BookingBlock;
use App\Domains\Booking\Models\BookingBlockedPhone;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Repositories\BlockedPhoneRepository;
use App\Domains\Booking\Repositories\BookingBlockRepository;
use App\Domains\Booking\Repositories\LocationSettingsRepository;
use App\Domains\Booking\Repositories\WorkingHoursRepository;
use App\Domains\Booking\Services\BookingSetupService;
use App\Domains\Booking\Support\BookingLinkBuilder;
use App\Domains\Users\Models\User;
use Illuminate\Support\Collection;

/**
 * What the Booking tab of the physio settings edits: the settings (created on first access), the
 * public link, every owned location with its offer and capacity, the weekly hours per location, the
 * upcoming time off, the blocked numbers and the page status. Ids stay integers; the HTTP layer encrypts them.
 */
final class BookingSettingsTab
{
    public function __construct(
        private readonly BookingSetupService $setup,
        private readonly BookingLinkBuilder $links,
        private readonly LocationSettingsRepository $locations,
        private readonly WorkingHoursRepository $hours,
        private readonly BookingBlockRepository $blocks,
        private readonly BookingPageStatusData $status,
        private readonly BlockedPhoneRepository $blockedPhones,
    ) {}

    /**
     * @return array{
     *     settings: BookingSettings,
     *     link: array{url: string, display: string},
     *     locations: list<array{id: int, name: string, address: string, offered: bool, capacity: int}>,
     *     hours: array<int, mixed>,
     *     blocks: Collection<int, BookingBlock>,
     *     blocked_numbers: Collection<int, BookingBlockedPhone>,
     *     page_status: array{state: string, tone: string, text: string, link_label: string|null, month_line: string, month: array{visits: int, bookings: int, conversion: int|null, sources: list<array{key: string, visits: int}>}, paused: bool},
     * }
     */
    public function for(User $therapist): array
    {
        $settings = $this->setup->bootstrap($therapist);
        $therapistId = (int) $therapist->id;
        $owned = $this->locations->ownedLocations($therapistId);
        $offers = $this->locations->settingsByLocation($therapistId);
        $hours = [];

        foreach ($owned as $location) {
            $hours[(int) $location->id] = $this->hours->rangesForLocation($therapistId, (int) $location->id);
        }

        return [
            'settings' => $settings,
            'link' => $this->link((string) $settings->slug),
            'locations' => $owned
                ->map(fn ($location): array => [
                    'id' => (int) $location->id,
                    'name' => (string) $location->name,
                    'address' => (string) ($location->address ?? ''),
                    'offered' => (bool) ($offers->get($location->id)?->offered ?? false),
                    'capacity' => (int) ($offers->get($location->id)?->capacity ?? 1),
                    'new_duration_min' => $offers->get($location->id)?->new_duration_min,
                    'returning_duration_min' => $offers->get($location->id)?->returning_duration_min,
                    'min_notice_hours' => $offers->get($location->id)?->min_notice_hours,
                    'daily_cap' => $offers->get($location->id)?->daily_cap,
                ])
                ->values()
                ->all(),
            'hours' => $hours,
            'blocks' => $this->blocks($therapist),
            'blocked_numbers' => $this->blockedPhones->listFor($therapistId),
            'page_status' => $this->status->for($therapist),
        ];
    }

    /**
     * Time off that has not ended yet, first one first.
     *
     * @return Collection<int, BookingBlock>
     */
    public function blocks(User $therapist): Collection
    {
        return $this->blocks->upcoming((int) $therapist->id, now()->toDateString())->values();
    }

    /**
     * @return Collection<int, BookingBlockedPhone>
     */
    public function blockedNumbers(User $therapist): Collection
    {
        return $this->blockedPhones->listFor((int) $therapist->id);
    }

    /**
     * @return array{url: string, display: string}
     */
    public function link(string $slug): array
    {
        return ['url' => $this->links->url($slug), 'display' => $this->links->display($slug)];
    }
}
