<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Booking\Models\BookingLocationSettings;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BookingLocationSettings>
 *
 * The default state creates an unrelated therapist and location, which is fine
 * for schema-level tests but wrong for behaviour: use `forPair()` whenever the
 * location must actually belong to the therapist, because nothing in the schema
 * enforces that (the two FKs live in different key spaces).
 */
class BookingLocationSettingsFactory extends Factory
{
    protected $model = BookingLocationSettings::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'therapist_id' => User::factory()->therapist(),
            'therapist_location_id' => TherapistLocation::factory(),
            'offered' => true,
            'capacity' => 1,
        ];
    }

    public function notOffered(): static
    {
        return $this->state(fn (array $attributes): array => ['offered' => false]);
    }

    public function capacity(int $capacity): static
    {
        return $this->state(fn (array $attributes): array => ['capacity' => $capacity]);
    }

    /**
     * Therapist user + a location that genuinely belongs to them.
     */
    public function forPair(int $therapistUserId, int $therapistLocationId): static
    {
        return $this->state(fn (array $attributes): array => [
            'therapist_id' => $therapistUserId,
            'therapist_location_id' => $therapistLocationId,
        ]);
    }
}
