<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Finance\Enums\TransactionType;
use App\Domains\Finance\Models\Transaction;
use App\Domains\Finance\Models\TransactionCategory;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Transaction>
 */
class TransactionFactory extends Factory
{
    protected $model = Transaction::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $type = fake()->randomElement([TransactionType::Income, TransactionType::Expense]);

        return [
            'therapist_id' => User::factory()->therapist(),
            'transaction_category_id' => TransactionCategory::query()
                ->whereNull('therapist_id')
                ->where('type', $type->value)
                ->inRandomOrder()
                ->value('id'),
            'type' => $type->value,
            'description' => fake()->sentence(4),
            'amount' => number_format(fake()->randomFloat(2, 20, 800), 2, '.', ''),
            'transaction_date' => fake()->dateTimeBetween('2026-01-01', '2026-07-18')->format('Y-m-d'),
        ];
    }

    public function income(): static
    {
        return $this->state(fn (array $attributes): array => [
            'type' => TransactionType::Income->value,
        ]);
    }

    public function expense(): static
    {
        return $this->state(fn (array $attributes): array => [
            'type' => TransactionType::Expense->value,
        ]);
    }
}
