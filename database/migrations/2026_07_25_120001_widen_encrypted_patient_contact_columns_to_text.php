<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Widen encrypted patient contact/insurance columns from varchar(255) to text.
 *
 * Laravel encrypted payloads are ~200 chars for short plaintext and overflow
 * varchar(255) at ~32 plaintext characters (Postgres raises SQLSTATE[22001]).
 */
return new class extends Migration
{
    /** @var list<string> */
    private const COLUMNS = [
        'emergency_contact_name',
        'emergency_contact_relation',
        'insurance_provider',
        'insurance_holder_name',
        'insurance_phone',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('patients')) {
            return;
        }

        foreach (self::COLUMNS as $column) {
            if (! Schema::hasColumn('patients', $column)) {
                continue;
            }

            DB::statement("ALTER TABLE patients ALTER COLUMN {$column} TYPE text");
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('patients')) {
            return;
        }

        foreach (self::COLUMNS as $column) {
            if (! Schema::hasColumn('patients', $column)) {
                continue;
            }

            DB::statement("ALTER TABLE patients ALTER COLUMN {$column} TYPE varchar(255)");
        }
    }
};
