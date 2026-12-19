<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Trigram indexes for the "contains" searches on users (patient, therapist and admin lists). Those
 * searches put a name match in an OR with email and phone, and Postgres only answers an OR from
 * indexes when every branch has one, so a single unindexed branch scanned the whole table.
 *
 * The first_name and last_name trigram indexes exist since 2026_07_15. This adds the middle name,
 * the two full-name expressions and email/phone. The expressions must stay byte for byte equal to
 * the ones in NameSearchService::FULL_NAME / FULL_NAME_WITH_MIDDLE, or the planner will not use them.
 * first_name and last_name are NOT NULL, so "||" gives the same string as CONCAT (which is not
 * immutable and so cannot be indexed).
 *
 * Plain CREATE INDEX (not CONCURRENTLY), as in the other index migrations: it runs in the migration
 * transaction, and the users table of a clinic is small.
 */
return new class extends Migration
{
    private const array INDEXES = [
        'users_middle_name_trgm_idx' => 'middle_name',
        'users_full_name_trgm_idx' => "(first_name || ' ' || last_name)",
        'users_full_name_middle_trgm_idx' => "(first_name || ' ' || COALESCE(middle_name, '') || ' ' || last_name)",
        'users_email_trgm_idx' => 'email',
        'users_phone_trgm_idx' => 'phone',
    ];

    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');

        foreach (self::INDEXES as $name => $expression) {
            DB::statement("CREATE INDEX IF NOT EXISTS {$name} ON users USING GIN ({$expression} gin_trgm_ops)");
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::INDEXES) as $name) {
            DB::statement("DROP INDEX IF EXISTS {$name}");
        }
    }
};
