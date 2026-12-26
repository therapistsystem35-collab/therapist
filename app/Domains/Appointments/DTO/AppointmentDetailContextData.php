<?php

declare(strict_types=1);

namespace App\Domains\Appointments\DTO;

use App\Domains\Sessions\Models\WorkoutSession;
use Illuminate\Support\Collection;

/**
 * Extra facts the appointment detail modal shows next to the appointment itself, all scoped to the
 * acting therapist.
 */
final readonly class AppointmentDetailContextData
{
    /**
     * @param  Collection<int, WorkoutSession>  $daySessions
     */
    public function __construct(
        public ?WorkoutSession $lastSession,
        public Collection $daySessions,
        public bool $dayPaid,
        public float $dayPaidTotal,
    ) {}

    public static function empty(): self
    {
        return new self(null, new Collection, false, 0.0);
    }
}
