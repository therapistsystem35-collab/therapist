<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Booking\Models\BookingBlock;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BookingBlock>
 */
class BookingBlockFactory extends Factory
{
    protected $model = BookingBlock::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $start = now()->addDays(7)->toDateString();

        return [
            'therapist_id' => User::factory()->therapist(),
            // Null means every location (spec 16.4) — the common case for a holiday.
            'therapist_location_id' => null,
            'start_date' => $start,
            'end_date' => $start,
            'start_time' => null,
            'end_time' => null,
            'label' => null,
        ];
    }

    public function dateRange(string $startDate, string $endDate): static
    {
        return $this->state(fn (array $attributes): array => [
            'start_date' => $startDate,
            'end_date' => $endDate,
        ]);
    }

    /**
     * Partial day: both times set, as the DB CHECK requires.
     */
    public function partialDay(string $startTime = '12:00:00', string $endTime = '14:00:00'): static
    {
        return $this->state(fn (array $attributes): array => [
            'start_time' => $startTime,
            'end_time' => $endTime,
        ]);
    }

    public function forLocation(int $therapistLocationId): static
    {
        return $this->state(fn (array $attributes): array => [
            'therapist_location_id' => $therapistLocationId,
        ]);
    }

    public function labelled(string $label = 'Vacation'): static
    {
        return $this->state(fn (array $attributes): array => ['label' => $label]);
    }
}
