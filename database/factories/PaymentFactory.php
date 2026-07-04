<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Subscriptions\Enums\PaymentStatus;
use App\Domains\Subscriptions\Models\Payment;
use App\Domains\Subscriptions\Models\Subscription;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    protected $model = Payment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'subscription_id' => Subscription::factory(),
            'amount' => fake()->randomFloat(2, 10, 200),
            'currency' => 'USD',
            'payment_provider' => 'demo',
            'transaction_id' => 'demo_'.Str::uuid()->toString(),
            'status' => PaymentStatus::Paid,
            'paid_at' => now(),
            'failed_at' => null,
            'invoice_number' => 'INV-'.fake()->unique()->numerify('######'),
            'provider_response' => ['mode' => 'demo'],
            'notes' => null,
        ];
    }

    public function paid(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => PaymentStatus::Paid,
            'paid_at' => now(),
            'failed_at' => null,
        ]);
    }

    public function failed(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => PaymentStatus::Failed,
            'paid_at' => null,
            'failed_at' => now(),
        ]);
    }

    public function pending(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => PaymentStatus::Pending,
            'paid_at' => null,
            'failed_at' => null,
        ]);
    }

    public function overdue(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => PaymentStatus::Overdue,
            'paid_at' => null,
            'failed_at' => null,
        ]);
    }

    public function refunded(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => PaymentStatus::Refunded,
            'paid_at' => null,
            'failed_at' => null,
        ]);
    }
}
