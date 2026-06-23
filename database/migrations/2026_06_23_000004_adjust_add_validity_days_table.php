<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('add_validity_days', function (Blueprint $table) {
            // The resulting end date is derived from the therapist profile, no need to snapshot it.
            if (Schema::hasColumn('add_validity_days', 'ends_at')) {
                $table->dropColumn('ends_at');
            }

            // Drop the foreign key constraint but keep the plain column reference.
            $table->dropForeign(['therapist_profile_id']);
        });
    }

    public function down(): void
    {
        Schema::table('add_validity_days', function (Blueprint $table) {
            $table->timestamp('ends_at')->nullable()->after('days');

            $table->foreign('therapist_profile_id')
                ->references('id')
                ->on('therapist_profiles')
                ->cascadeOnDelete();
        });
    }
};
