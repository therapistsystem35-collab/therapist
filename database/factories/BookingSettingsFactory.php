<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Booking\Enums\ApprovalMode;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<BookingSettings>
 *
 * Defaults mirror spec 5.1 so a factory row equals a freshly created settings
 * row, and a test that changes nothing is testing the documented defaults.
 */
class BookingSettingsFactory extends Factory
{
    protected $model = BookingSettings::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'therapist_id' => User::factory()->therapist(),
            'enabled' => false,
            'slug' => 'dr-'.Str::lower(Str::random(10)),
            'new_duration_min' => 60,
            'returning_duration_min' => 45,
            'buffer_min' => 0,
            'slot_step_min' => null,
            'min_notice_hours' => 3,
            'horizon_days' => 30,
            'daily_cap' => null,
            'approval_mode' => ApprovalMode::Manual->value,
            'response_window_hours' => 24,
            'cancel_cutoff_hours' => 12,
            'strike_limit' => 2,
            'max_upcoming_per_phone' => 2,
            'intake_enabled' => true,
        ];
    }

    public function enabled(): static
    {
        return $this->state(fn (array $attributes): array => ['enabled' => true]);
    }

    public function autoAcceptReturning(): static
    {
        return $this->state(fn (array $attributes): array => [
            'approval_mode' => ApprovalMode::AutoReturning->value,
        ]);
    }

    public function autoAcceptAll(): static
    {
        return $this->state(fn (array $attributes): array => [
            'approval_mode' => ApprovalMode::AutoAll->value,
        ]);
    }

    public function forTherapist(int $therapistUserId): static
    {
        return $this->state(fn (array $attributes): array => [
            'therapist_id' => $therapistUserId,
        ]);
    }
}
