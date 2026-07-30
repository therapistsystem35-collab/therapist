<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contact_submissions', function (Blueprint $table): void {
            $table->string('enquiry_type')->nullable()->after('phone');
            $table->timestamp('submitted_at')->nullable()->after('user_agent');

            $table->index('submitted_at');
        });
    }

    public function down(): void
    {
        Schema::table('contact_submissions', function (Blueprint $table): void {
            $table->dropIndex(['submitted_at']);
            $table->dropColumn(['enquiry_type', 'submitted_at']);
        });
    }
};
