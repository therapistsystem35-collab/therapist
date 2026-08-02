<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('ai_assistant_turn_logs');

        $catalogIds = DB::table('addon_catalog')
            ->where('addon_key', 'ai')
            ->pluck('id');

        if ($catalogIds->isEmpty()) {
            return;
        }

        $addonIds = DB::table('therapist_addons')
            ->whereIn('addon_catalog_id', $catalogIds)
            ->pluck('id');

        if ($addonIds->isNotEmpty()) {
            DB::table('addon_payments')
                ->whereIn('therapist_addon_id', $addonIds)
                ->delete();

            DB::table('therapist_addons')
                ->whereIn('id', $addonIds)
                ->delete();
        }

        DB::table('addon_catalog')
            ->whereIn('id', $catalogIds)
            ->delete();
    }

    public function down(): void
    {
        // Irreversible: turn logs and AI catalog product intentionally removed.
    }
};
