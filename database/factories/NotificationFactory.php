<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Notifications\Enums\Clinical\ClinicalNotificationType;
use App\Domains\Notifications\Enums\Discipline\PhysioNotificationType;
use App\Domains\Notifications\Enums\System\SystemNotificationType;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Notification>
 */
class NotificationFactory extends Factory
{
    protected $model = Notification::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $type = fake()->randomElement([
            ...ClinicalNotificationType::cases(),
            ...PhysioNotificationType::cases(),
            ...SystemNotificationType::cases(),
        ]);

        $to = User::factory();

        return [
            'from_user_id' => User::factory()->therapist(),
            'to_user_id' => $to,
            'user_id' => $to,
            'type' => $type->value,
            'title' => $type->label(),
            'message' => fake()->sentence(8),
            'body' => fake()->sentence(8),
            'status' => fake()->randomElement(['unread', 'read']),
            'read_at' => null,
            'severity' => null,
            'metadata' => null,
        ];
    }

    public function unread(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => 'unread',
            'read_at' => null,
        ]);
    }

    public function read(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => 'read',
            'read_at' => now(),
        ]);
    }
}
