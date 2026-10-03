<?php

declare(strict_types=1);

namespace App\Domains\Booking\DTO;

final readonly class SlotData
{
    public const string MORNING = 'morning';

    public const string AFTERNOON = 'afternoon';

    public const string EVENING = 'evening';

    public function __construct(
        /** Practice local date, Y-m-d. */
        public string $date,
        /** Practice local wall clock, H:i. */
        public string $startTime,
        /** Practice local wall clock when the session ends (buffer excluded), H:i. */
        public string $endTime,
        public int $durationMin,
        public string $partOfDay,
        /** For example "Beirut time". */
        public string $zoneLabel,
    ) {}

    public static function partOfDayFor(string $startTime): string
    {
        return match (true) {
            $startTime < '12:00' => self::MORNING,
            $startTime < '17:00' => self::AFTERNOON,
            default => self::EVENING,
        };
    }

    /**
     * @return array{date: string, start_time: string, end_time: string, duration_min: int, part_of_day: string, zone_label: string}
     */
    public function toArray(): array
    {
        return [
            'date' => $this->date,
            'start_time' => $this->startTime,
            'end_time' => $this->endTime,
            'duration_min' => $this->durationMin,
            'part_of_day' => $this->partOfDay,
            'zone_label' => $this->zoneLabel,
        ];
    }
}
