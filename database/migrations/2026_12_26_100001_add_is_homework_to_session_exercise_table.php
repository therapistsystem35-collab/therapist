<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Whether an exercise assigned to a session is homework (the patient sees it in the portal) or done in clinic only.
 * Existing rows become homework: until now every assigned exercise was shown to the patient, so nothing disappears.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('session_exercise', function (Blueprint $table): void {
            $table->boolean('is_homework')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('session_exercise', function (Blueprint $table): void {
            $table->dropColumn('is_homework');
        });
    }
};
