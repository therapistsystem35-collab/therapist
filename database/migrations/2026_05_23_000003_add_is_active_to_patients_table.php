<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Adds the manual-override active flag on `patients`.
     *
     * Combined with open-case detection (see Patient::isEffectivelyActive),
     * this provides the single source of truth for patient status:
     *
     *  - `is_active = true`  + ≥1 case with status='active'  → Active
     *  - `is_active = true`  + no open cases                  → Inactive (derived)
     *  - `is_active = false` (any case state)                 → Inactive (forced)
     *
     * The raw boolean column is what the dashboard counter and the
     * inactivity background job query against — they must remain fast
     * single-index scans, never relationship traversals. That is why
     * `is_active` is plain (NOT encrypted) and carries an index.
     */
    public function up(): void
    {
        Schema::table('patients', function (Blueprint $table): void {
            if (! Schema::hasColumn('patients', 'is_active')) {
                $table->boolean('is_active')->default(true);
            }
        });

        if (! $this->indexExists('patients_is_active_index')) {
            Schema::table('patients', function (Blueprint $table): void {
                $table->index('is_active');
            });
        }
    }

    public function down(): void
    {
        if ($this->indexExists('patients_is_active_index')) {
            Schema::table('patients', function (Blueprint $table): void {
                $table->dropIndex(['is_active']);
            });
        }

        Schema::table('patients', function (Blueprint $table): void {
            if (Schema::hasColumn('patients', 'is_active')) {
                $table->dropColumn('is_active');
            }
        });
    }

    private function indexExists(string $name): bool
    {
        $rows = \Illuminate\Support\Facades\DB::select(
            "SELECT indexname FROM pg_indexes WHERE tablename = 'patients' AND indexname = ?",
            [$name],
        );

        return $rows !== [];
    }
};
