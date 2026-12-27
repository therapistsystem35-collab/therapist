<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * One category per name, enforced by the database instead of a check before the insert.
 *
 * - System categories (therapist_id null): unique on (type, name), exact. Their names are constants in code,
 *   and an exact key lets firstOrCreate()'s createOrFirst() find the winner after a unique violation, so two
 *   first payments at once no longer make two "Session Fees" rows (only one of which sumSessionPayments() read).
 * - A therapist's own categories: unique on (therapist_id, type, lower(name)), the same case-insensitive rule
 *   TransactionCategoryService already checks.
 *
 * Duplicates that already exist are merged first: their transactions move to the oldest row of the group and
 * the newer rows are deleted. Same name and type, so the totals are unchanged. down() drops the indexes only.
 */
return new class extends Migration
{
    private const string SYSTEM_INDEX = 'transaction_categories_system_name_unique';

    private const string THERAPIST_INDEX = 'transaction_categories_therapist_name_unique';

    public function up(): void
    {
        DB::transaction(function (): void {
            $this->mergeDuplicates(
                'SELECT id, MIN(id) OVER (PARTITION BY type, name) AS keep_id
                 FROM transaction_categories WHERE therapist_id IS NULL',
            );
            $this->mergeDuplicates(
                'SELECT id, MIN(id) OVER (PARTITION BY therapist_id, type, LOWER(name)) AS keep_id
                 FROM transaction_categories WHERE therapist_id IS NOT NULL',
            );
        });

        DB::statement('CREATE UNIQUE INDEX '.self::SYSTEM_INDEX.' ON transaction_categories (type, name) WHERE therapist_id IS NULL');
        DB::statement('CREATE UNIQUE INDEX '.self::THERAPIST_INDEX.' ON transaction_categories (therapist_id, type, LOWER(name)) WHERE therapist_id IS NOT NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS '.self::THERAPIST_INDEX);
        DB::statement('DROP INDEX IF EXISTS '.self::SYSTEM_INDEX);
    }

    private function mergeDuplicates(string $groupsSql): void
    {
        $duplicates = collect(DB::select($groupsSql))
            ->filter(static fn (object $row): bool => (int) $row->id !== (int) $row->keep_id);

        foreach ($duplicates as $row) {
            DB::table('transactions')
                ->where('transaction_category_id', (int) $row->id)
                ->update(['transaction_category_id' => (int) $row->keep_id]);

            DB::table('transaction_categories')->where('id', (int) $row->id)->delete();
        }
    }
};
