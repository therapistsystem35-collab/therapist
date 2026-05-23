<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Adds the missing `end_date` column to `medication_history`. The
     * model, DTOs, service, repository and Livewire form were already
     * wired for end_date, but the underlying column was never created —
     * causing the second date picker in the medication add row to map
     * to nothing.
     *
     * Plain nullable date — NOT encrypted. Only `medicationm_name` and
     * `dosage` carry the sensitive-PHI `encrypted` cast on this table.
     *
     * No backfill needed: every existing row is treated as ongoing
     * (end_date = NULL).
     */
    public function up(): void
    {
        Schema::table('medication_history', function (Blueprint $table): void {
            if (! Schema::hasColumn('medication_history', 'end_date')) {
                $table->date('end_date')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('medication_history', function (Blueprint $table): void {
            if (Schema::hasColumn('medication_history', 'end_date')) {
                $table->dropColumn('end_date');
            }
        });
    }
};
