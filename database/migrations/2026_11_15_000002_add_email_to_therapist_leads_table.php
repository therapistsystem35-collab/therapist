<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Adds an optional email to leads. A lead now needs at least one of phone, Instagram handle or
 * email. Emails are stored trimmed and lowercase by the application, so the partial unique index
 * on the plain column is case-insensitive in practice. Additive: no existing row is changed, and
 * every existing row already satisfies the wider CHECK.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('therapist_leads', function (Blueprint $table): void {
            $table->string('email', 254)->nullable();
        });

        DB::statement('CREATE UNIQUE INDEX therapist_leads_email_unique ON therapist_leads (email) WHERE email IS NOT NULL');

        DB::statement('ALTER TABLE therapist_leads DROP CONSTRAINT IF EXISTS therapist_leads_phone_or_instagram');

        DB::statement(<<<'SQL'
            ALTER TABLE therapist_leads
            ADD CONSTRAINT therapist_leads_has_contact
            CHECK (phone_digits IS NOT NULL OR instagram_handle IS NOT NULL OR email IS NOT NULL)
        SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE therapist_leads DROP CONSTRAINT IF EXISTS therapist_leads_has_contact');
        DB::statement('DROP INDEX IF EXISTS therapist_leads_email_unique');

        Schema::table('therapist_leads', function (Blueprint $table): void {
            $table->dropColumn('email');
        });

        // Email-only leads may exist by now, and they lose their only contact when the column
        // goes. Deleting them to make the old CHECK pass would lose data, so the old CHECK comes
        // back NOT VALID: it applies to new and updated rows, existing rows are not checked.
        DB::statement(<<<'SQL'
            ALTER TABLE therapist_leads
            ADD CONSTRAINT therapist_leads_phone_or_instagram
            CHECK (phone_digits IS NOT NULL OR instagram_handle IS NOT NULL) NOT VALID
        SQL);
    }
};
