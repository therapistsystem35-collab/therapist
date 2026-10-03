<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Models\TherapistProfile;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TherapistLocation>
 *
 * No factory existed before T1 — tests built locations by hand with
 * TherapistLocation::create() or looked them up after seeding. Booking needs one
 * everywhere, since every request belongs to exactly one location.
 *
 * Note the FK: `therapist_profile_id` points at `therapist_profiles.id`, NOT
 * `users.id`. Booking tables key their `therapist_id` on `users.id`, so pair this
 * with `forTherapistUser()` when both must agree.
 */
class TherapistLocationFactory extends Factory
{
    protected $model = TherapistLocation::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'therapist_profile_id' => TherapistProfile::factory(),
            'name' => fake()->randomElement(['Main Clinic', 'Downtown Branch', 'Verdun Clinic', 'Hamra Center'])
                .' '.fake()->unique()->numberBetween(1, 9999),
            'address' => fake()->address(),
            'phone' => fake()->numerify('+9611######'),
            'maps_url' => 'https://maps.google.com/?q='.fake()->latitude().','.fake()->longitude(),
            'latitude' => fake()->latitude(33, 34),
            'longitude' => fake()->longitude(35, 36),
            'is_default' => false,
        ];
    }

    public function default(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_default' => true,
        ]);
    }

    /**
     * Soft-deleted, which is what "inactive location" means in this schema
     * (decision 9) — there is no `is_active` column.
     */
    public function softDeleted(): static
    {
        return $this->state(fn (array $attributes): array => [
            'deleted_at' => now(),
        ]);
    }

    /**
     * Attach to the profile owned by a given therapist USER id, resolving the
     * profile hop so callers don't have to.
     */
    public function forTherapistUser(int $therapistUserId): static
    {
        return $this->state(function (array $attributes) use ($therapistUserId): array {
            $profileId = TherapistProfile::query()
                ->where('user_id', $therapistUserId)
                ->value('id');

            return [
                'therapist_profile_id' => $profileId
                    ?? TherapistProfile::factory()->create(['user_id' => $therapistUserId])->id,
            ];
        });
    }

    public function withoutMapsUrl(): static
    {
        return $this->state(fn (array $attributes): array => [
            'maps_url' => null,
            'latitude' => null,
            'longitude' => null,
        ]);
    }
}
