<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Actions;

use App\Domains\Appointments\DTO\TherapistAppointmentStatsData;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Interface\Repositories\IAppointmentRepository;
use App\Domains\Appointments\Repositories\AppointmentRepository;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Stat-card reads for the Physio Appointments page.
 * Cache key strings and 30s TTL are frozen — do not rename without busting
 * every writer (page invalidateCache + this Action).
 */
final class GetTherapistAppointmentStatsAction
{
    public const int CACHE_TTL_SECONDS = 30;

    public function __construct(
        private readonly IAppointmentRepository $appointments,
    ) {}

    public function execute(int $therapistId): TherapistAppointmentStatsData
    {
        return new TherapistAppointmentStatsData(
            todayCount: $this->todayCount($therapistId),
            remainingWeekCount: $this->remainingWeekCount($therapistId),
            missedWeekCount: $this->missedWeekCount($therapistId),
        );
    }

    public function todayCount(int $therapistId): int
    {
        $today = Carbon::now()->format('Y-m-d');

        return (int) Cache::remember(
            self::todayCountKey($therapistId),
            Carbon::now()->addSeconds(self::CACHE_TTL_SECONDS),
            fn (): int => $this->appointments->countForDate($therapistId, $today),
        );
    }

    public function remainingWeekCount(int $therapistId): int
    {
        $today = Carbon::now()->format('Y-m-d');
        $weekEnd = Carbon::now()->endOfWeek(Carbon::SATURDAY)->format('Y-m-d');

        return (int) Cache::remember(
            self::remainingWeekKey($therapistId),
            Carbon::now()->addSeconds(self::CACHE_TTL_SECONDS),
            fn (): int => $this->appointments->countForRange(
                therapistId: $therapistId,
                start: $today,
                end: $weekEnd,
                status: AppointmentStatus::Scheduled->value,
            ),
        );
    }

    public function missedWeekCount(int $therapistId): int
    {
        $weekStart = Carbon::now()->startOfWeek(Carbon::SUNDAY)->format('Y-m-d');
        $weekEnd = Carbon::now()->endOfWeek(Carbon::SATURDAY)->format('Y-m-d');

        return (int) Cache::remember(
            self::missedWeekKey($therapistId),
            Carbon::now()->addSeconds(self::CACHE_TTL_SECONDS),
            fn (): int => $this->appointments->countByStatusForWeek(
                therapistId: $therapistId,
                status: AppointmentStatus::Missed,
                start: $weekStart,
                end: $weekEnd,
            ),
        );
    }

    public static function todayCountKey(int $therapistId): string
    {
        return "therapist:{$therapistId}:appt_today_count";
    }

    public static function remainingWeekKey(int $therapistId): string
    {
        return "therapist:{$therapistId}:appt_remaining_week";
    }

    public static function missedWeekKey(int $therapistId): string
    {
        return "therapist:{$therapistId}:appt_missed_week";
    }

    /**
     * Bust active + legacy week-tile keys after appointment writes.
     */
    public static function forgetCache(int $therapistId): void
    {
        Cache::forget(self::todayCountKey($therapistId));
        Cache::forget(self::remainingWeekKey($therapistId));
        Cache::forget(self::missedWeekKey($therapistId));
        Cache::forget(AppointmentRepository::thisWeekCountKey($therapistId));

        // Legacy keys from the previous "this-week" tile design.
        Cache::forget("therapist:{$therapistId}:appt_week_sessions");
        Cache::forget("therapist:{$therapistId}:appt_week_patients");
        Cache::forget("therapist:{$therapistId}:appt_week_cancelled");
    }
}
