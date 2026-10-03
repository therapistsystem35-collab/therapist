<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Core\Audit\Services\AuditLogService;
use App\Domains\Booking\Interface\ILocationSettingsRepository;
use App\Domains\Booking\Models\BookingLocationSettings;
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
        private readonly ILocationSettingsRepository $locations,
        private readonly BookingLocationGuard $guard,
        private readonly BookingSetupService $setup,
        private readonly AuditLogService $audit,
    ) {}

    /**
     * @param  list<array{location_id: mixed, offered: mixed, capacity: mixed}>  $rows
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
                    'locations' => 'Patients at the same time must be a number from 1 to 10 for '.$location->name.'.',
                ]);
            }

            $clean[$location->id] = [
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

                if ($before !== null && $before->offered === $row['offered'] && $before->capacity === $row['capacity']) {
                    continue;
                }

                $this->locations->upsert($therapist->id, $locationId, $row['offered'], $row['capacity']);

                $old[$row['name']] = $before === null ? 'not set' : ($before->offered ? 'offered, ' : 'not offered, ').$before->capacity.' at a time';
                $new[$row['name']] = ($row['offered'] ? 'offered, ' : 'not offered, ').$row['capacity'].' at a time';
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
