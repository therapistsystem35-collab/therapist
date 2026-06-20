<?php

declare(strict_types=1);

use App\Domains\Finance\Models\Transaction;
use App\Domains\Finance\Models\TransactionCategory;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $orphanedRentIds = TransactionCategory::query()
            ->whereNotNull('therapist_id')
            ->where('type', 'income')
            ->whereRaw('LOWER(name) = ?', ['rent'])
            ->whereDoesntHave('transactions')
            ->pluck('id');

        if ($orphanedRentIds->isNotEmpty()) {
            DB::table('transaction_categories')
                ->whereIn('id', $orphanedRentIds)
                ->delete();
        }
    }

    public function down(): void
    {
        // Irreversible data cleanup — orphaned mis-typed custom rows are not restored.
    }
};
