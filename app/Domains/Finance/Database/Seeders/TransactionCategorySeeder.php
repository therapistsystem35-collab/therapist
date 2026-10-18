<?php

declare(strict_types=1);

namespace App\Domains\Finance\Database\Seeders;

use App\Domains\Finance\Models\TransactionCategory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class TransactionCategorySeeder extends Seeder
{
    public function run(): void
    {
        $defaults = [
            ['type' => 'income',  'name' => 'Session Fees'],
            ['type' => 'income',  'name' => 'Consultation'],
            ['type' => 'income',  'name' => 'Insurance Reimbursement'],
            ['type' => 'income',  'name' => 'Other Income'],
            ['type' => 'expense', 'name' => 'Rent'],
            ['type' => 'expense', 'name' => 'Utilities'],
            ['type' => 'expense', 'name' => 'Supplies'],
            ['type' => 'expense', 'name' => 'Equipment'],
            ['type' => 'expense', 'name' => 'Salaries'],
            ['type' => 'expense', 'name' => 'Other Expense'],
        ];

        $existingKeys = DB::table('transaction_categories')
            ->whereNull('therapist_id')
            ->whereIn('name', array_column($defaults, 'name'))
            ->get(['type', 'name'])
            ->map(static fn (object $row): string => (string) $row->type.'|'.(string) $row->name)
            ->all();

        $existingLookup = array_fill_keys($existingKeys, true);
        $now = now();
        $toInsert = [];

        foreach ($defaults as $row) {
            $key = $row['type'].'|'.$row['name'];

            if (isset($existingLookup[$key])) {
                continue;
            }

            $toInsert[] = [
                'therapist_id' => null,
                'type' => $row['type'],
                'name' => $row['name'],
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($toInsert !== []) {
            TransactionCategory::query()->insert($toInsert);
        }
    }
}
