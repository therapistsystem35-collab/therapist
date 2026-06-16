<?php

declare(strict_types=1);

use App\Domains\Finance\Models\TransactionCategory;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const MERGED_NAMES = [
        'Generator / Fuel',
        'Water',
        'Internet & Phone',
    ];

    public function up(): void
    {
        $orphanedIds = TransactionCategory::query()
            ->whereNull('therapist_id')
            ->where('type', 'expense')
            ->whereIn('name', self::MERGED_NAMES)
            ->whereDoesntHave('transactions')
            ->pluck('id');

        if ($orphanedIds->isNotEmpty()) {
            DB::table('transaction_categories')
                ->whereIn('id', $orphanedIds)
                ->delete();
        }

        TransactionCategory::firstOrCreate(
            ['therapist_id' => null, 'type' => 'expense', 'name' => 'Utilities'],
        );
    }

    public function down(): void
    {
        // Irreversible category consolidation — merged rows are not restored.
    }
};
