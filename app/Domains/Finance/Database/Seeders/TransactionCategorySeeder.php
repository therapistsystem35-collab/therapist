<?php

declare(strict_types=1);

namespace App\Domains\Finance\Database\Seeders;

use App\Domains\Finance\Models\TransactionCategory;
use Illuminate\Database\Seeder;

class TransactionCategorySeeder extends Seeder
{
    public function run(): void
    {
        $defaults = [
            ['type' => 'income',  'name' => 'Session Fees'],
            ['type' => 'income',  'name' => 'Consultation'],
            ['type' => 'income',  'name' => 'Package / Bundle Sales'],
            ['type' => 'income',  'name' => 'Insurance Reimbursement'],
            ['type' => 'income',  'name' => 'Other Income'],
            ['type' => 'expense', 'name' => 'Rent'],
            ['type' => 'expense', 'name' => 'Electricity'],
            ['type' => 'expense', 'name' => 'Utilities'],
            ['type' => 'expense', 'name' => 'Supplies'],
            ['type' => 'expense', 'name' => 'Equipment'],
            ['type' => 'expense', 'name' => 'Salaries'],
            ['type' => 'expense', 'name' => 'Software & Subscriptions'],
            ['type' => 'expense', 'name' => 'Other Expense'],
        ];

        foreach ($defaults as $row) {
            TransactionCategory::firstOrCreate(
                ['therapist_id' => null, 'type' => $row['type'], 'name' => $row['name']],
            );
        }
    }
}
