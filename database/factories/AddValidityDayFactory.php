<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Subscriptions\Enums\AddValidityDaySource;
use App\Domains\Subscriptions\Models\AddValidityDay;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AddValidityDay>
 */
class AddValidityDayFactory extends Factory
{
    protected $model = AddValidityDay::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $days = fake()->numberBetween(1, 90);
        $fromDate = now();

        return [
            'therapist_id' => User::factory()->therapist(),
            'therapist_profile_id' => TherapistProfile::factory(),
            'days' => $days,
            'from_date' => $fromDate,
            'to_date' => $fromDate->copy()->addDays($days),
            'notes' => fake()->optional()->sentence(),
        ];
    }

    public function source(AddValidityDaySource $source): static
    {
        return $this->state(fn (array $attributes): array => [
            'source' => $source,
        ]);
    }
}
