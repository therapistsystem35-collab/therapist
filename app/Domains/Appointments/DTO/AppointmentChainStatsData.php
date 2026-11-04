<?php

declare(strict_types=1);

namespace App\Domains\Appointments\DTO;

/**
 * Status breakdown of one patient's appointment chain. `upcoming` is a subset of the
 * Scheduled rows (see AppointmentUpcomingRule), so the parts need not add up to `total`.
 */
final readonly class AppointmentChainStatsData
{
    public function __construct(
        public int $total,
        public int $completed,
        public int $cancelled,
        public int $missed,
        public int $upcoming,
    ) {}

    /**
     * @return array{total: int, completed: int, cancelled: int, missed: int, upcoming: int}
     */
    public function toArray(): array
    {
        return [
            'total' => $this->total,
            'completed' => $this->completed,
            'cancelled' => $this->cancelled,
            'missed' => $this->missed,
            'upcoming' => $this->upcoming,
        ];
    }
}
