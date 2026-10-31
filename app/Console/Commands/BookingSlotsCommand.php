<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Booking\DTO\SlotData;
use App\Domains\Booking\DTO\SlotQueryData;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Interface\Services\IAvailabilityService;
use Illuminate\Console\Command;

/**
 * Dev helper: prints one day's online booking slots for a therapist and
 * location, plus how many candidate start times each rule rejected. Read only.
 */
final class BookingSlotsCommand extends Command
{
    protected $signature = 'booking:slots
                            {therapistId : users.id of the therapist}
                            {locationId : therapist_locations.id}
                            {date : Practice local date, Y-m-d}
                            {type=new : new or returning}';

    protected $description = 'Show online booking slots for one day and why other start times were refused (not for production)';

    public function handle(IAvailabilityService $availability): int
    {
        if (app()->isProduction()) {
            $this->error('booking:slots is a local sanity check and does not run in production.');

            return self::FAILURE;
        }

        $type = BookingPatientType::tryFrom((string) $this->argument('type'));

        if ($type === null) {
            $this->error('Type must be "new" or "returning".');

            return self::INVALID;
        }

        $result = $availability->diagnose(new SlotQueryData(
            therapistId: (int) $this->argument('therapistId'),
            therapistLocationId: (int) $this->argument('locationId'),
            date: (string) $this->argument('date'),
            patientType: $type,
        ));

        if ($result->closedReason !== null) {
            $this->warn('No slots. The whole day is closed: '.$result->closedReason);

            return self::SUCCESS;
        }

        $first = $result->slots[0] ?? null;
        $this->line(sprintf(
            '%d slot(s) on %s for a %s patient%s',
            count($result->slots),
            (string) $this->argument('date'),
            $type->value,
            $first !== null ? ' ('.$first->durationMin.' min, '.$first->zoneLabel.')' : '',
        ));

        foreach ([SlotData::MORNING, SlotData::AFTERNOON, SlotData::EVENING] as $part) {
            $times = array_map(
                fn (SlotData $slot): string => $slot->startTime.'-'.$slot->endTime,
                array_values(array_filter($result->slots, fn (SlotData $slot): bool => $slot->partOfDay === $part)),
            );

            $this->line(sprintf('  %-10s %s', ucfirst($part), $times === [] ? '-' : implode('  ', $times)));
        }

        if ($result->rejected !== []) {
            $this->newLine();
            $this->line('Rejected candidates by rule:');
            foreach ($result->rejected as $rule => $count) {
                $this->line(sprintf('  %-20s %d', $rule, $count));
            }
        }

        return self::SUCCESS;
    }
}
