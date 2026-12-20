<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ledger of `templates:split-rom-strength`: which new ROM / Muscle Strength form entry the command made from which old
 * "ROM & Strength Assessment" entry, and a fingerprint of what it wrote, so `--rollback` removes only its own copies and
 * leaves alone any copy a therapist changed afterwards. Schema only: this migration writes no rows.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('form_entry_splits', function (Blueprint $table): void {
            $table->id();
            $table->uuid('run_id');
            $table->foreignId('old_form_entry_id')->constrained('form_entries')->cascadeOnDelete();
            // Null once a therapist deletes the copy; rollback then keeps the old entry hidden and reports it.
            $table->foreignId('new_form_entry_id')->nullable()->constrained('form_entries')->nullOnDelete();
            $table->string('part', 16);
            // sha256 of the copy's filled_at and answers as written; a different value later means a therapist edited it.
            $table->string('fingerprint', 64);
            $table->timestamp('created_at')->nullable();

            $table->unique(['old_form_entry_id', 'part']);
            $table->index('run_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('form_entry_splits');
    }
};
