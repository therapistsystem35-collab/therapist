<?php

declare(strict_types=1);

namespace Database\Factories;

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
        return [
            'therapist_id' => User::factory()->therapist(),
            'therapist_profile_id' => TherapistProfile::factory(),
            'days' => fake()->numberBetween(1, 90),
            'notes' => fake()->optional()->sentence(),
        ];
    }
}
