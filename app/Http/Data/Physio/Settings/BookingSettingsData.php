<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Settings;

use App\Core\Support\EncryptedId;
use App\Domains\Booking\Models\BookingBlock;
use App\Domains\Booking\Models\BookingSettings;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** GET /api/physio/settings/booking: the booking tab, and the answer of each save on it. */
#[MapOutputName(SnakeCaseMapper::class)]
final class BookingSettingsData extends Data
{
    /**
     * @param  list<BookingSettingsLocationData>  $locations
     * @param  array<string, object>  $hours  per location id, the ranges ({start, end}) per weekday ('0' Sunday … '6' Saturday); an object, so the weekday keys stay keys
     * @param  list<BookingBlockData>  $blocks
     * @param  list<BookingBlockedNumberData>  $blockedNumbers
     */
    public function __construct(
        public BookingSettingsFormData $form,
        public BookingLinkData $link,
        public array $locations,
        public array $hours,
        public array $blocks,
        public array $blockedNumbers,
        public BookingPageStatusViewData $pageStatus,
    ) {}

    /**
     * @param  array<string, mixed>  $tab  BookingSettingsTab::for()
     */
    public static function forTab(array $tab): self
    {
        /** @var BookingSettings $settings */
        $settings = $tab['settings'];
        // EncryptedId is randomized, so one id must be encoded once: the hours keys, the locations and the
        // blocks all have to carry the same string for the same location.
        $encoded = [];
        $encode = static function (int $id) use (&$encoded): string {
            return $encoded[$id] ??= EncryptedId::encode($id);
        };
        $hours = [];

        foreach ($tab['hours'] as $locationId => $ranges) {
            // An object, not an array: a list with numeric keys would be renumbered, which would move
            // weekday 1 to 0 (Monday would read as Sunday) and so on.
            $hours[$encode((int) $locationId)] = (object) $ranges;
        }

        return new self(
            form: BookingSettingsFormData::forSettings($settings),
            link: BookingLinkData::from($tab['link']),
            locations: array_map(
                static fn (array $location): BookingSettingsLocationData => new BookingSettingsLocationData(
                    id: $encode((int) $location['id']),
                    name: (string) $location['name'],
                    address: (string) $location['address'],
                    offered: (bool) $location['offered'],
                    capacity: (int) $location['capacity'],
                    newDurationMin: $location['new_duration_min'] ?? null,
                    returningDurationMin: $location['returning_duration_min'] ?? null,
                    minNoticeHours: $location['min_notice_hours'] ?? null,
                    dailyCap: $location['daily_cap'] ?? null,
                ),
                $tab['locations'],
            ),
            hours: $hours,
            blocks: $tab['blocks']->map(static fn (BookingBlock $block): BookingBlockData => BookingBlockData::forBlock($block, $encode))->values()->all(),
            blockedNumbers: $tab['blocked_numbers']->map(BookingBlockedNumberData::forRow(...))->values()->all(),
            pageStatus: BookingPageStatusViewData::from($tab['page_status']),
        );
    }
}
