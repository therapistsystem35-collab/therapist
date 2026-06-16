<?php

declare(strict_types=1);

use App\Domains\Finance\Models\TransactionCategory;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $orphanedIds = TransactionCategory::query()
            ->whereNotNull('therapist_id')
            ->where('type', 'expense')
            ->whereRaw('LOWER(name) = ?', ['internet'])
            ->whereDoesntHave('transactions')
            ->pluck('id');

        if ($orphanedIds->isNotEmpty()) {
            DB::table('transaction_categories')
                ->whereIn('id', $orphanedIds)
                ->delete();
        }
    }

    public function down(): void
    {
        // Irreversible data cleanup — orphaned custom rows are not restored.
    }
};
