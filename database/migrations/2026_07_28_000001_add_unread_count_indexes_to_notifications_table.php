<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notifications', function (Blueprint $table): void {
            $table->index(['user_id', 'read_at'], 'notifications_user_id_read_at_index');
            $table->index(['to_user_id', 'read_at'], 'notifications_to_user_id_read_at_index');
        });
    }

    public function down(): void
    {
        Schema::table('notifications', function (Blueprint $table): void {
            $table->dropIndex('notifications_user_id_read_at_index');
            $table->dropIndex('notifications_to_user_id_read_at_index');
        });
    }
};
