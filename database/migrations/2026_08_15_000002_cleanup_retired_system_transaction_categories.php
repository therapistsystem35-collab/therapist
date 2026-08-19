<?php

declare(strict_types=1);

use App\Domains\Finance\Models\TransactionCategory;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

return new class extends Migration
{
    /**
     * @var list<array{from: string, to: string, type: string}>
     */
    private const RETIRED_CATEGORIES = [
        ['from' => 'Electricity', 'to' => 'Utilities', 'type' => 'expense'],
        ['from' => 'Software & Subscriptions', 'to' => 'Other Expense', 'type' => 'expense'],
        ['from' => 'Package / Bundle Sales', 'to' => 'Other Income', 'type' => 'income'],
    ];

    public function up(): void
    {
        foreach (self::RETIRED_CATEGORIES as $category) {
            DB::transaction(function () use ($category): void {
                $retired = TransactionCategory::query()
                    ->whereNull('therapist_id')
                    ->where('type', $category['type'])
                    ->where('name', $category['from'])
                    ->first();

                if ($retired === null) {
                    return;
                }

                $target = TransactionCategory::firstOrCreate([
                    'therapist_id' => null,
                    'type' => $category['type'],
                    'name' => $category['to'],
                ]);

                DB::table('transactions')
                    ->where('transaction_category_id', $retired->id)
                    ->update(['transaction_category_id' => $target->id]);

                $retired->delete();
            });
        }

        $counts = DB::table('transaction_categories')
            ->select('type', DB::raw('COUNT(*) as aggregate'))
            ->whereNull('therapist_id')
            ->groupBy('type')
            ->pluck('aggregate', 'type')
            ->map(fn ($count): int => (int) $count)
            ->all();

        Log::info('System transaction category cleanup completed.', [
            'income_count' => $counts['income'] ?? 0,
            'expense_count' => $counts['expense'] ?? 0,
        ]);
    }

    public function down(): void
    {
        // Irreversible system category cleanup; retired rows are not restored.
    }
};
