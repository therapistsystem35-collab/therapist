<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('notifications')
            ->where('title', 'New Device Login Detected')
            ->delete();
    }

    public function down(): void
    {
        // One-time data cleanup; deleted alert rows are intentionally not restored.
    }
};
