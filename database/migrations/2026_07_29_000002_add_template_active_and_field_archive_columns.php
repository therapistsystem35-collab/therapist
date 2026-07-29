<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('templates', function (Blueprint $table): void {
            $table->boolean('is_active')->default(true)->after('level');
        });

        Schema::table('template_fields', function (Blueprint $table): void {
            $table->timestamp('archived_at')->nullable()->after('order_indx');
        });
    }

    public function down(): void
    {
        Schema::table('template_fields', function (Blueprint $table): void {
            $table->dropColumn('archived_at');
        });

        Schema::table('templates', function (Blueprint $table): void {
            $table->dropColumn('is_active');
        });
    }
};
