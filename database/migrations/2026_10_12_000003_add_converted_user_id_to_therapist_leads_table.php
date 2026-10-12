<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('therapist_leads', function (Blueprint $table): void {
            $table->foreignId('converted_user_id')->nullable()->after('source')->constrained('users')->nullOnDelete();
            $table->index('converted_user_id', 'therapist_leads_converted_user_id_index');
        });
    }

    public function down(): void
    {
        Schema::table('therapist_leads', function (Blueprint $table): void {
            $table->dropIndex('therapist_leads_converted_user_id_index');
            $table->dropConstrainedForeignId('converted_user_id');
        });
    }
};
