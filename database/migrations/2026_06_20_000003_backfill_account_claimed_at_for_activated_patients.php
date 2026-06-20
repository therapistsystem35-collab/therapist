<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

return new class extends Migration
{
    public function up(): void
    {
        $fallbackUserIds = DB::table('users')
            ->where('role', 'patient')
            ->where('account_activated', true)
            ->whereNull('account_claimed_at')
            ->whereNull('activated_at')
            ->whereNotNull('updated_at')
            ->pluck('id');

        $backfilledCount = DB::table('users')
            ->where('role', 'patient')
            ->where('account_activated', true)
            ->whereNull('account_claimed_at')
            ->whereRaw('COALESCE(activated_at, updated_at) IS NOT NULL')
            ->update([
                'account_claimed_at' => DB::raw('COALESCE(activated_at, updated_at)'),
            ]);

        if ($fallbackUserIds->isNotEmpty()) {
            Log::warning('account_claimed_at backfill used updated_at fallback for legacy rows.', [
                'user_ids' => $fallbackUserIds->all(),
                'count' => $fallbackUserIds->count(),
            ]);
        }

        Log::info('account_claimed_at backfill completed.', [
            'rows_backfilled' => $backfilledCount,
            'fallback_rows' => $fallbackUserIds->count(),
        ]);

        $remainingGapCount = DB::table('users')
            ->where('role', 'patient')
            ->where('account_activated', true)
            ->whereNull('account_claimed_at')
            ->count();

        if ($remainingGapCount > 0) {
            $unbackfillableIds = DB::table('users')
                ->where('role', 'patient')
                ->where('account_activated', true)
                ->whereNull('account_claimed_at')
                ->pluck('id');

            throw new RuntimeException(sprintf(
                'account_claimed_at backfill stopped: %d activated patient row(s) remain with no usable activated_at or updated_at (user ids: %s).',
                $remainingGapCount,
                $unbackfillableIds->implode(', '),
            ));
        }
    }

    public function down(): void
    {
        // Restore pre-backfill gap for rows stamped from activated_at or updated_at fallback.
        DB::table('users')
            ->where('role', 'patient')
            ->where('account_activated', true)
            ->whereNotNull('account_claimed_at')
            ->where(function ($query): void {
                $query->whereColumn('account_claimed_at', 'activated_at')
                    ->orWhere(function ($query): void {
                        $query->whereNull('activated_at')
                            ->whereColumn('account_claimed_at', 'updated_at');
                    });
            })
            ->update(['account_claimed_at' => null]);
    }
};
