<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\Finance\Database\Seeders\TransactionCategorySeeder;
use App\Domains\Finance\Enums\TransactionType;
use App\Domains\Finance\Models\Transaction;
use App\Domains\Finance\Models\TransactionCategory;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class TransactionTestSeeder extends Seeder
{
    public function run(): void
    {
        (new TransactionCategorySeeder())->run();

        $therapistUser = User::query()->where('email', 'physio@example.com')->first();

        if ($therapistUser === null) {
            $this->command?->error('physio@example.com not found. Run DatabaseSeeder first.');

            return;
        }

        $therapist = $therapistUser->therapistProfile;

        if ($therapist === null) {
            return;
        }

        $categories = $this->resolveCategories();

        if ($categories === null) {
            return;
        }

        Transaction::query()->where('therapist_id', $therapistUser->id)->delete();

        $year = Carbon::now()->year;

        /** @var array<int, array{income: list<array{0: string, 1: string, 2: float}>, expense: list<array{0: string, 1: string, 2: float}>}> $janToJun */
        $janToJun = [
            1 => [
                'income'  => [
                    ['Session Fees', 'January sessions', 480.00],
                    ['Consultation', 'New patient consults', 120.00],
                ],
                'expense' => [
                    ['Rent', 'January rent', 250.00],
                    ['Electricity', 'January utilities', 55.00],
                ],
            ],
            2 => [
                'income'  => [
                    ['Session Fees', 'February sessions', 520.00],
                    ['Other Income', 'Workshop fee', 90.00],
                ],
                'expense' => [
                    ['Rent', 'February rent', 250.00],
                    ['Supplies', 'Clinic supplies', 65.00],
                ],
            ],
            3 => [
                'income'  => [
                    ['Session Fees', 'March sessions', 610.00],
                    ['Consultation', 'March consults', 140.00],
                ],
                'expense' => [
                    ['Rent', 'March rent', 250.00],
                    ['Equipment', 'Treatment table pad', 120.00],
                ],
            ],
            4 => [
                'income'  => [
                    ['Session Fees', 'April sessions', 680.00],
                    ['Consultation', 'April consults', 95.00],
                ],
                'expense' => [
                    ['Rent', 'April rent', 250.00],
                    ['Electricity', 'April utilities', 60.00],
                    ['Software & Subscriptions', 'EMR subscription', 45.00],
                ],
            ],
            5 => [
                'income'  => [
                    ['Session Fees', 'May sessions', 500.00],
                ],
                'expense' => [
                    ['Rent', 'May rent', 200.00],
                ],
            ],
            6 => [
                'income'  => [
                    ['Session Fees', 'June sessions batch A', 750.00],
                    ['Session Fees', 'June sessions batch B', 350.00],
                    ['Session Fees', 'Today session payment', 120.00],
                    ['Session Fees', 'Last week group session', 280.00],
                    ['Consultation', 'Initial consultation', 85.00],
                ],
                'expense' => [
                    ['Rent', 'June rent', 300.00],
                    ['Electricity', 'June utilities', 50.00],
                    ['Equipment', 'Resistance bands', 45.00],
                    ['Supplies', 'Supplies restock', 75.00],
                ],
            ],
        ];

        foreach ($janToJun as $month => $profile) {
            $monthStart = Carbon::create($year, $month, 1)->startOfMonth();
            $dayOffset  = 0;

            foreach ($profile['income'] as [$categoryName, $description, $amount]) {
                $this->createTransaction(
                    therapistId: $therapistUser->id,
                    categories: $categories,
                    type: TransactionType::Income,
                    categoryName: $categoryName,
                    description: $description,
                    amount: $amount,
                    date: $monthStart->copy()->addDays(min($dayOffset, 20)),
                );
                $dayOffset += 4;
            }

            $dayOffset = 1;

            foreach ($profile['expense'] as [$categoryName, $description, $amount]) {
                $this->createTransaction(
                    therapistId: $therapistUser->id,
                    categories: $categories,
                    type: TransactionType::Expense,
                    categoryName: $categoryName,
                    description: $description,
                    amount: $amount,
                    date: $monthStart->copy()->addDays(min($dayOffset, 24)),
                );
                $dayOffset += 5;
            }
        }

        // Pin a few June rows to the current week for Weekly chart demo
        $now           = Carbon::now();
        $thisWeekStart = $now->copy()->startOfWeek(Carbon::MONDAY);

        if ((int) $now->month === 6) {
            $lastWeekStart = $now->copy()->subWeek()->startOfWeek(Carbon::MONDAY);

            Transaction::query()
                ->where('therapist_id', $therapistUser->id)
                ->where('description', 'Today session payment')
                ->update(['transaction_date' => $now->toDateString()]);

            Transaction::query()
                ->where('therapist_id', $therapistUser->id)
                ->where('description', 'Initial consultation')
                ->update(['transaction_date' => $thisWeekStart->copy()->addDays(1)->toDateString()]);

            Transaction::query()
                ->where('therapist_id', $therapistUser->id)
                ->where('description', 'Resistance bands')
                ->update(['transaction_date' => $thisWeekStart->copy()->addDays(2)->toDateString()]);

            Transaction::query()
                ->where('therapist_id', $therapistUser->id)
                ->where('description', 'Last week group session')
                ->update(['transaction_date' => $lastWeekStart->copy()->addDays(2)->toDateString()]);
        }

        $this->command?->info('Seeded Jan–Jun income statement demo data for physio@example.com.');
    }

    /**
     * @return array<string, TransactionCategory>|null
     */
    private function resolveCategories(): ?array
    {
        $names = [
            'Session Fees',
            'Consultation',
            'Other Income',
            'Rent',
            'Electricity',
            'Equipment',
            'Supplies',
            'Software & Subscriptions',
        ];

        $resolved = [];

        foreach ($names as $name) {
            $type = in_array($name, ['Session Fees', 'Consultation', 'Other Income'], true)
                ? TransactionType::Income->value
                : TransactionType::Expense->value;

            $category = TransactionCategory::query()
                ->whereNull('therapist_id')
                ->where('type', $type)
                ->where('name', $name)
                ->first();

            if ($category === null) {
                return null;
            }

            $resolved[$name] = $category;
        }

        return $resolved;
    }

    /**
     * @param  array<string, TransactionCategory>  $categories
     */
    private function createTransaction(
        int $therapistId,
        array $categories,
        TransactionType $type,
        string $categoryName,
        string $description,
        float $amount,
        Carbon $date,
    ): void {
        Transaction::create([
            'therapist_id'            => $therapistId,
            'transaction_category_id' => $categories[$categoryName]->id,
            'type'                    => $type->value,
            'description'             => $description,
            'amount'                  => number_format($amount, 2, '.', ''),
            'transaction_date'        => $date->toDateString(),
        ]);
    }
}
