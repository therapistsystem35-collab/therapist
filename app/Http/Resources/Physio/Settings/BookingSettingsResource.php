<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Settings;

use App\Core\Support\EncryptedId;
use App\Domains\Booking\Models\BookingSettings;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The Booking tab (BookingSettingsTab::for()): the settings form, the public link, the locations
 * with offer and capacity, the weekly hours keyed by location id, the upcoming time off, the blocked
 * numbers and the page status. Also the answer of saving the tab.
 */
final class BookingSettingsResource extends JsonResource
{
    /**
     * @param  array<string, mixed>  $tab  BookingSettingsTab::for()
     */
    public function __construct(array $tab)
    {
        parent::__construct($tab);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array<string, mixed> $tab */
        $tab = $this->resource;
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
            // An object, not an array: JsonResource renumbers an array with numeric keys, which would move
            // weekday 1 to 0 (Monday would read as Sunday) and so on.
            $hours[$encode((int) $locationId)] = (object) $ranges;
        }

        return [
            'form' => [
                'enabled' => (bool) $settings->enabled,
                'new_duration_min' => $settings->new_duration_min,
                'returning_duration_min' => $settings->returning_duration_min,
                'buffer_min' => $settings->buffer_min,
                'min_notice_hours' => $settings->min_notice_hours,
                'horizon_days' => $settings->horizon_days,
                'cancel_cutoff_hours' => $settings->cancel_cutoff_hours,
                'max_upcoming_per_phone' => $settings->max_upcoming_per_phone,
                'notify_email' => (bool) $settings->notify_email,
                'max_patient_changes' => (int) ($settings->max_patient_changes ?? 2),
            ],
            'link' => $tab['link'],
            'locations' => array_map(
                static fn (array $location): array => [...$location, 'id' => $encode((int) $location['id'])],
                $tab['locations'],
            ),
            'hours' => $hours,
            'blocks' => BookingBlocksResource::rows($tab['blocks'], $encode),
            'blocked_numbers' => BookingBlockedNumbersResource::rows($tab['blocked_numbers']),
            'page_status' => $tab['page_status'],
        ];
    }
}
