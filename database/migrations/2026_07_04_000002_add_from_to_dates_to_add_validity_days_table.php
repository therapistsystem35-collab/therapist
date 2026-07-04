<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('add_validity_days', function (Blueprint $table) {
            $table->timestamp('from_date')->nullable()->after('days');
            $table->timestamp('to_date')->nullable()->after('from_date');
        });

        DB::table('add_validity_days')
            ->orderBy('id')
            ->lazyById()
            ->each(function (object $row): void {
                if ($row->created_at === null) {
                    return;
                }

                $fromDate = Carbon::parse((string) $row->created_at);

                DB::table('add_validity_days')
                    ->where('id', $row->id)
                    ->update([
                        'from_date' => $fromDate,
                        'to_date' => $fromDate->copy()->addDays((int) $row->days),
                    ]);
            });
    }

    public function down(): void
    {
        Schema::table('add_validity_days', function (Blueprint $table) {
            $table->dropColumn(['from_date', 'to_date']);
        });
    }
};
