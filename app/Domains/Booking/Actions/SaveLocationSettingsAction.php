<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Core\Audit\Services\AuditLogService;
use App\Domains\Booking\Models\BookingLocationSettings;
use App\Domains\Booking\Repositories\LocationSettingsRepository;
use App\Domains\Booking\Services\BookingLocationGuard;
use App\Domains\Booking\Services\BookingSetupService;
use App\Domains\Booking\Support\ResolvesBookingTherapist;
use App\Domains\Booking\Support\WritesBookingAudit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SaveLocationSettingsAction
{
    use ResolvesBookingTherapist;
    use WritesBookingAudit;

    public function __construct(
        private readonly LocationSettingsRepository $locations,
        private readonly BookingLocationGuard $guard,
        private readonly BookingSetupService $setup,
        private readonly AuditLogService $audit,
    ) {}

    /** Allowed range of each of a location's own values, and the step it moves in. */
    private const array OVERRIDE_RULES = [
        'new_duration_min' => [15, 180, 5],
        'returning_duration_min' => [15, 180, 5],
        'min_notice_hours' => [0, 72, 1],
        'daily_cap' => [1, 100, 1],
    ];

    /**
     * @param  list<array<string, mixed>>  $rows  location_id, offered, capacity and, optionally, the location's own values
     */
    public function execute(array $rows): void
    {
        $therapist = $this->therapist();

        $clean = [];

        foreach ($rows as $row) {
            $location = $this->guard->assertOwned($therapist->id, $row['location_id'] ?? null, 'locations');

            $capacity = $row['capacity'] ?? null;
            $capacityValid = is_int($capacity) || (is_string($capacity) && ctype_digit($capacity));

            if (! $capacityValid
                || (int) $capacity < BookingLocationSettings::MIN_CAPACITY
                || (int) $capacity > BookingLocationSettings::MAX_CAPACITY) {
                throw ValidationException::withMessages([
                    'locations' => __('booking.settings.errors.capacity', ['location' => $location->name]),
                ]);
            }

            $overrides = [];

            foreach (self::OVERRIDE_RULES as $key => [$min, $max, $step]) {
                if (! array_key_exists($key, $row)) {
                    continue;
                }

                $value = $row[$key];

                if ($value === null || $value === '') {
                    $overrides[$key] = null;

                    continue;
                }

                if (! (is_int($value) || (is_string($value) && ctype_digit($value)))
                    || (int) $value < $min || (int) $value > $max || (int) $value % $step !== 0) {
                    throw ValidationException::withMessages([
                        'locations' => __('booking.settings.errors.location_'.$key, ['location' => $location->name]),
                    ]);
                }

                $overrides[$key] = (int) $value;
            }

            $clean[$location->id] = [
                'overrides' => $overrides,
                'name' => $location->name,
                'offered' => filter_var($row['offered'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'capacity' => (int) $capacity,
            ];
        }

        DB::transaction(function () use ($therapist, $clean): void {
            $this->setup->bootstrap($therapist);
            $existing = $this->locations->settingsByLocation($therapist->id);

            $old = [];
            $new = [];

            foreach ($clean as $locationId => $row) {
                $before = $existing->get($locationId);

                $changed = array_filter(
                    $row['overrides'],
                    static fn (?int $value, string $key): bool => $before?->getAttribute($key) !== $value,
                    ARRAY_FILTER_USE_BOTH,
                );

                if ($before !== null && $before->offered === $row['offered'] && $before->capacity === $row['capacity'] && $changed === []) {
                    continue;
                }

                $this->locations->upsert($therapist->id, $locationId, $row['offered'], $row['capacity'], $row['overrides']);

                $own = static fn (array $values): string => implode('', array_map(
                    static fn (string $key, ?int $value): string => ', '.str_replace('_', ' ', $key).': '.($value ?? 'clinic setting'),
                    array_keys($values),
                    $values,
                ));
                $old[$row['name']] = $before === null ? 'not set' : ($before->offered ? 'offered, ' : 'not offered, ').$before->capacity.' at a time'.$own(array_intersect_key($before->only(BookingLocationSettings::OVERRIDES), $changed));
                $new[$row['name']] = ($row['offered'] ? 'offered, ' : 'not offered, ').$row['capacity'].' at a time'.$own($changed);
            }

            if ($new === []) {
                return;
            }

            $this->audit(
                $this->audit,
                'booking_settings.updated',
                $therapist,
                'booking_settings',
                null,
                ['section' => 'locations', 'locations' => $old],
                ['section' => 'locations', 'locations' => $new],
            );
        });
    }
}
