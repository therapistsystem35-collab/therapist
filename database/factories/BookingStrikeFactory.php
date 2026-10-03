<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Models\BookingStrike;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BookingStrike>
 *
 * The appointment is created online-origin, because only online-origin
 * appointments earn strikes (spec 14.2).
 */
class BookingStrikeFactory extends Factory
{
    protected $model = BookingStrike::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'therapist_id' => User::factory()->therapist(),
            'phone_hash' => bin2hex(random_bytes(32)),
            'appointment_schedule_id' => AppointmentSchedule::factory()->onlineBooking(),
            'created_at' => now(),
        ];
    }

    public function forPhone(int $therapistUserId, string $phoneHash): static
    {
        return $this->state(fn (array $attributes): array => [
            'therapist_id' => $therapistUserId,
            'phone_hash' => $phoneHash,
        ]);
    }
}
