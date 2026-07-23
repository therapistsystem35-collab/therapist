<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        DB::table('addon_catalog')->updateOrInsert(
            ['addon_key' => 'ai'],
            [
                'name' => 'AI Assistant',
                'price' => 15.00,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        );
    }

    public function down(): void
    {
        DB::table('addon_catalog')->where('addon_key', 'ai')->delete();
    }
};
