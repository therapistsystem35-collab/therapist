<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\Finance\Database\Seeders\TransactionCategorySeeder;
use App\Domains\Finance\Enums\TransactionType;
use App\Domains\Finance\Models\Transaction;
use App\Domains\Finance\Models\TransactionCategory;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Database\Seeders\FullDemo\FullDemoScale;
use Illuminate\Database\Seeder;

/**
 * Income statement demo data for physio@example.com — Jan 1 through Aug 6.
 */
class TransactionTestSeeder extends Seeder
{
    public function run(): void
    {
        (new TransactionCategorySeeder)->run();

        $therapistUser = User::query()->where('email', 'physio@example.com')->first();

        if ($therapistUser === null) {
            $this->command?->error('physio@example.com not found. Run DatabaseSeeder first.');

            return;
        }

        if ($therapistUser->therapistProfile === null) {
            return;
        }

        $categories = $this->resolveCategories();

        if ($categories === null) {
            return;
        }

        Transaction::query()->where('therapist_id', $therapistUser->id)->delete();

        $year = (int) Carbon::parse(FullDemoScale::DATE_START)->year;

        /** @var array<int, array{income: list<array{0: string, 1: string, 2: float}>, expense: list<array{0: string, 1: string, 2: float}>}> $byMonth */
        $byMonth = [
            1 => [
                'income' => [
                    ['Session Fees', 'January sessions', 480.00],
                    ['Consultation', 'New patient consults', 120.00],
                ],
                'expense' => [
                    ['Rent', 'January rent', 250.00],
                    ['Electricity', 'January utilities', 55.00],
                ],
            ],
            2 => [
                'income' => [
                    ['Session Fees', 'February sessions', 520.00],
                    ['Other Income', 'Workshop fee', 90.00],
                ],
                'expense' => [
                    ['Rent', 'February rent', 250.00],
                    ['Supplies', 'Clinic supplies', 65.00],
                ],
            ],
            3 => [
                'income' => [
                    ['Session Fees', 'March sessions', 610.00],
                    ['Consultation', 'March consults', 140.00],
                ],
                'expense' => [
                    ['Rent', 'March rent', 250.00],
                    ['Equipment', 'Treatment table pad', 120.00],
                ],
            ],
            4 => [
                'income' => [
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
                'income' => [
                    ['Session Fees', 'May sessions', 500.00],
                    ['Consultation', 'May consults', 110.00],
                ],
                'expense' => [
                    ['Rent', 'May rent', 200.00],
                    ['Supplies', 'May clinic supplies', 40.00],
                ],
            ],
            6 => [
                'income' => [
                    ['Session Fees', 'June sessions batch A', 750.00],
                    ['Session Fees', 'June sessions batch B', 350.00],
                    ['Consultation', 'June initial consultations', 160.00],
                ],
                'expense' => [
                    ['Rent', 'June rent', 300.00],
                    ['Electricity', 'June utilities', 50.00],
                    ['Equipment', 'Resistance bands', 45.00],
                    ['Supplies', 'Supplies restock', 75.00],
                ],
            ],
            7 => [
                'income' => [
                    ['Session Fees', 'July sessions early month', 420.00],
                    ['Session Fees', 'July sessions mid month', 380.00],
                    ['Session Fees', 'Today session payment', 120.00],
                    ['Session Fees', 'Last week group session', 280.00],
                    ['Consultation', 'Initial consultation', 85.00],
                    ['Other Income', 'July workshop deposit', 75.00],
                ],
                'expense' => [
                    ['Rent', 'July rent', 300.00],
                    ['Electricity', 'July utilities', 58.00],
                    ['Software & Subscriptions', 'July software', 45.00],
                    ['Supplies', 'July supplies', 62.00],
                ],
            ],
            8 => [
                'income' => [
                    ['Session Fees', 'August sessions early month', 390.00],
                    ['Session Fees', 'August sessions mid month', 310.00],
                    ['Consultation', 'August initial consultations', 95.00],
                    ['Other Income', 'August workshop fee', 80.00],
                ],
                'expense' => [
                    ['Rent', 'August rent', 300.00],
                    ['Electricity', 'August utilities', 52.00],
                    ['Supplies', 'August supplies', 48.00],
                ],
            ],
        ];

        foreach ($byMonth as $month => $profile) {
            $monthStart = Carbon::create($year, $month, 1)->startOfMonth();
            $monthCap = $month === 8
                ? Carbon::parse(FullDemoScale::DATE_END)
                : $monthStart->copy()->endOfMonth();

            $dayOffset = 0;

            foreach ($profile['income'] as [$categoryName, $description, $amount]) {
                $date = $monthStart->copy()->addDays(min($dayOffset, max(0, $monthStart->diffInDays($monthCap))));
                if ($date->gt($monthCap)) {
                    $date = $monthCap->copy();
                }

                $this->createTransaction(
                    therapistId: $therapistUser->id,
                    categories: $categories,
                    type: TransactionType::Income,
                    categoryName: $categoryName,
                    description: $description,
                    amount: $amount,
                    date: $date,
                );
                $dayOffset += 4;
            }

            $dayOffset = 1;

            foreach ($profile['expense'] as [$categoryName, $description, $amount]) {
                $date = $monthStart->copy()->addDays(min($dayOffset, max(0, $monthStart->diffInDays($monthCap))));
                if ($date->gt($monthCap)) {
                    $date = $monthCap->copy();
                }

                $this->createTransaction(
                    therapistId: $therapistUser->id,
                    categories: $categories,
                    type: TransactionType::Expense,
                    categoryName: $categoryName,
                    description: $description,
                    amount: $amount,
                    date: $date,
                );
                $dayOffset += 5;
            }
        }

        // Pin a few rows to the current week for Weekly chart demo (when viewing in July/August 2026).
        $now = Carbon::now();
        $thisWeekStart = $now->copy()->startOfWeek(Carbon::MONDAY);

        if ((int) $now->year === $year && in_array((int) $now->month, [7, 8], true)) {
            $lastWeekStart = $now->copy()->subWeek()->startOfWeek(Carbon::MONDAY);
            $cap = Carbon::parse(FullDemoScale::DATE_END);

            $pin = static function (string $description, Carbon $date) use ($therapistUser, $cap): void {
                $safe = $date->gt($cap) ? $cap->copy() : $date;
                Transaction::query()
                    ->where('therapist_id', $therapistUser->id)
                    ->where('description', $description)
                    ->update(['transaction_date' => $safe->toDateString()]);
            };

            if ((int) $now->month === 7) {
                $pin('Today session payment', $now->copy());
                $pin('Initial consultation', $thisWeekStart->copy()->addDays(1));
                $pin('Last week group session', $lastWeekStart->copy()->addDays(2));
                $pin('July sessions mid month', Carbon::parse('2026-07-14'));
            }

            if ((int) $now->month === 8) {
                $pin('August sessions early month', $now->copy());
                $pin('August initial consultations', $thisWeekStart->copy()->addDays(1));
                $pin('August sessions mid month', $lastWeekStart->copy()->addDays(2));
            }

            $pin('Resistance bands', Carbon::parse('2026-06-12'));
        }

        $this->command?->info(sprintf(
            'Seeded %s → %s income statement demo data for physio@example.com.',
            FullDemoScale::DATE_START,
            FullDemoScale::DATE_END,
        ));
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
            'therapist_id' => $therapistId,
            'transaction_category_id' => $categories[$categoryName]->id,
            'type' => $type->value,
            'description' => $description,
            'amount' => number_format($amount, 2, '.', ''),
            'transaction_date' => $date->toDateString(),
        ]);
    }
}
