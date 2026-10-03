<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Booking\Models\BookingSlugHistory;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<BookingSlugHistory>
 */
class BookingSlugHistoryFactory extends Factory
{
    protected $model = BookingSlugHistory::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'therapist_id' => User::factory()->therapist(),
            'slug' => 'old-'.Str::lower(Str::random(10)),
            'mode' => BookingSlugHistory::MODE_REDIRECT,
            'created_at' => now(),
        ];
    }

    public function dead(): static
    {
        return $this->state(fn (array $attributes): array => [
            'mode' => BookingSlugHistory::MODE_DEAD,
        ]);
    }
}
