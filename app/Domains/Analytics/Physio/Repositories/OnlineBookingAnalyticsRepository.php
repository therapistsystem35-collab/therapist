<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Physio\Repositories;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/** Counts confirmed online appointments in the selected date range. */
final class OnlineBookingAnalyticsRepository
{
    /** @return array{total: int, new_patients: int, returning_patients: int} */
    public function summarize(int $therapistId, Carbon $from, Carbon $to): array
    {
        if ($therapistId <= 0) {
            return self::empty();
        }

        $counts = DB::table('appointment_schedules as appointments')
            ->join('booking_requests as requests', 'requests.appointment_schedule_id', '=', 'appointments.id')
            ->where('appointments.therapist_id', $therapistId)
            ->where('requests.status', 'accepted')
            ->where('appointments.source', 'online_booking')
            ->whereBetween('appointments.date', [$from->toDateString(), $to->toDateString()])
            ->where('appointments.status', '!=', 'cancelled')
            ->selectRaw("COUNT(DISTINCT CASE WHEN requests.patient_type = 'new' THEN appointments.id END) AS new_patients")
            ->selectRaw("COUNT(DISTINCT CASE WHEN requests.patient_type = 'returning' THEN appointments.id END) AS returning_patients")
            ->first();

        $new = (int) ($counts->new_patients ?? 0);
        $returning = (int) ($counts->returning_patients ?? 0);

        return ['total' => $new + $returning, 'new_patients' => $new, 'returning_patients' => $returning];
    }

    /** @return array{total: int, new_patients: int, returning_patients: int} */
    private static function empty(): array
    {
        return ['total' => 0, 'new_patients' => 0, 'returning_patients' => 0];
    }
}
