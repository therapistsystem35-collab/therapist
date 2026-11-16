<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Adds the pipeline fields used by the weekly lead import and lets a lead exist with only an
 * Instagram handle. Additive: no existing row is changed. Existing rows all have a phone, so
 * they satisfy the new CHECK.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('therapist_leads', function (Blueprint $table): void {
            $table->string('type', 16)->nullable()->index();
            $table->string('city', 120)->nullable();
            $table->string('region', 120)->nullable()->index();
            $table->string('instagram_handle', 30)->nullable();
            $table->string('website', 500)->nullable();
            $table->unsignedInteger('followers')->nullable()->index();
            $table->date('found_at')->nullable()->index();
            $table->string('external_id', 64)->nullable()->index();
            $table->string('import_batch', 64)->nullable()->index();
        });

        Schema::table('therapist_leads', function (Blueprint $table): void {
            // The unique index on phone_digits stays; Postgres allows many NULLs in it.
            $table->string('phone')->nullable()->change();
            $table->string('phone_digits', 30)->nullable()->change();
        });

        DB::statement('CREATE UNIQUE INDEX therapist_leads_instagram_handle_unique ON therapist_leads (instagram_handle) WHERE instagram_handle IS NOT NULL');

        DB::statement(<<<'SQL'
            ALTER TABLE therapist_leads
            ADD CONSTRAINT therapist_leads_phone_or_instagram
            CHECK (phone_digits IS NOT NULL OR instagram_handle IS NOT NULL)
        SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE therapist_leads DROP CONSTRAINT IF EXISTS therapist_leads_phone_or_instagram');
        DB::statement('DROP INDEX IF EXISTS therapist_leads_instagram_handle_unique');

        Schema::table('therapist_leads', function (Blueprint $table): void {
            $table->dropIndex(['type']);
            $table->dropIndex(['region']);
            $table->dropIndex(['followers']);
            $table->dropIndex(['found_at']);
            $table->dropIndex(['external_id']);
            $table->dropIndex(['import_batch']);
            $table->dropColumn([
                'type',
                'city',
                'region',
                'instagram_handle',
                'website',
                'followers',
                'found_at',
                'external_id',
                'import_batch',
            ]);
        });

        // phone and phone_digits stay nullable on purpose. Restoring NOT NULL would fail as soon
        // as an Instagram-only lead exists, and deleting those leads to make it pass would lose data.
    }
};
