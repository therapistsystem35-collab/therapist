<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Optional therapist title ("Dr.", "Mr.", "Ms.", "Mrs.") shown before the name in reminders and on
 * the public booking pages. Nullable: existing therapists stay without a title, so no reminder text
 * changes until a therapist picks one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('therapist_profiles', function (Blueprint $table): void {
            $table->string('title', 10)->nullable()->after('reminder_display_name');
        });
    }

    public function down(): void
    {
        Schema::table('therapist_profiles', function (Blueprint $table): void {
            $table->dropColumn('title');
        });
    }
};
