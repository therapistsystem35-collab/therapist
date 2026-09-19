<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TherapistProfile>
 */
class TherapistProfileFactory extends Factory
{
    protected $model = TherapistProfile::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->therapist()->state(fn (): array => [
                'phone' => fake()->unique()->numerify('+96171######'),
                'date_of_birth' => now()->subYears(30)->toDateString(),
            ]),
            'type' => fake()->randomElement(array_map(
                static fn (TherapistType $type): string => $type->value,
                TherapistType::cases(),
            )),
            'license_nb' => fake()->bothify('LIC-####'),
            'clinic_address' => fake()->address(),
            'panel_theme' => 'colored',
            'timezone' => 'Asia/Beirut',
        ];
    }

    public function physicalTherapist(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => 'Physical Therapist',
        ]);
    }

    /**
     * Attaches a default "Main Clinic" location — the realistic production
     * state (every therapist gets one via signup or the legacy backfill).
     * Opt-in rather than automatic: TherapistLocationServiceTest relies on
     * factory-built profiles starting with zero locations to exercise its
     * CRUD guards (first-location-becomes-default, last-location delete
     * block, etc.), so this can't be unconditional on every profile.
     */
    public function withDefaultLocation(): static
    {
        return $this->afterCreating(function (TherapistProfile $profile): void {
            $profile->locations()->create([
                'name' => 'Main Clinic',
                'address' => filled($profile->clinic_address) ? trim($profile->clinic_address) : null,
                'phone' => filled($profile->phone) ? trim($profile->phone) : null,
                'is_default' => true,
            ]);
        });
    }

    public function active(): static
    {
        return $this->afterCreating(function (TherapistProfile $profile): void {
            $profile->user->update(['is_active' => true]);
        });
    }

    public function suspended(): static
    {
        return $this->state(fn (array $attributes): array => [
            'user_id' => User::factory()->therapist()->state(fn (): array => [
                'is_active' => false,
                'phone' => fake()->unique()->numerify('+96171######'),
                'date_of_birth' => now()->subYears(30)->toDateString(),
            ]),
        ]);
    }
}
