<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('injuries', function (Blueprint $table): void {
            $table->timestamp('report_generated_at')->nullable()->after('notes');
        });

        $backfilledCount = DB::table('injuries')
            ->where('status', 'closed')
            ->whereNull('report_generated_at')
            ->whereRaw('COALESCE(end_date, updated_at) IS NOT NULL')
            ->update([
                'report_generated_at' => DB::raw('COALESCE(end_date, updated_at)'),
            ]);

        Log::info('injuries.report_generated_at backfill completed.', [
            'rows_backfilled' => $backfilledCount,
        ]);
    }

    public function down(): void
    {
        DB::table('injuries')
            ->where('status', 'closed')
            ->whereNotNull('report_generated_at')
            ->whereRaw('report_generated_at = COALESCE(end_date, updated_at)')
            ->update(['report_generated_at' => null]);

        Schema::table('injuries', function (Blueprint $table): void {
            $table->dropColumn('report_generated_at');
        });
    }
};
