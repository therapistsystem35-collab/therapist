<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Booking\Models\BookingWorkingHours;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BookingWorkingHours>
 */
class BookingWorkingHoursFactory extends Factory
{
    protected $model = BookingWorkingHours::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'therapist_id' => User::factory()->therapist(),
            'therapist_location_id' => TherapistLocation::factory(),
            // Monday 09:00–17:00. A fixed, valid window keeps the DB CHECK
            // (start < end) satisfied without random-range flakiness.
            'weekday' => 1,
            'start_time' => '09:00:00',
            'end_time' => '17:00:00',
        ];
    }

    public function onWeekday(int $weekday): static
    {
        return $this->state(fn (array $attributes): array => ['weekday' => $weekday]);
    }

    public function between(string $startTime, string $endTime): static
    {
        return $this->state(fn (array $attributes): array => [
            'start_time' => $startTime,
            'end_time' => $endTime,
        ]);
    }

    public function forPair(int $therapistUserId, int $therapistLocationId): static
    {
        return $this->state(fn (array $attributes): array => [
            'therapist_id' => $therapistUserId,
            'therapist_location_id' => $therapistLocationId,
        ]);
    }
}
