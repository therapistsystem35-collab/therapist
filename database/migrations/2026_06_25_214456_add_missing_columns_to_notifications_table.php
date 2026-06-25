<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notifications', function (Blueprint $table): void {
            if (! Schema::hasColumn('notifications', 'user_id')) {
                $table->foreignId('user_id')->nullable()->after('id')->constrained('users')->cascadeOnDelete();
            }

            if (! Schema::hasColumn('notifications', 'body')) {
                $table->text('body')->nullable()->after('title');
            }

            if (! Schema::hasColumn('notifications', 'read_at')) {
                $table->timestamp('read_at')->nullable()->after('type');
            }

            if (! Schema::hasColumn('notifications', 'severity')) {
                $table->string('severity')->nullable()->after('read_at');
            }
        });

        DB::table('notifications')
            ->whereNull('user_id')
            ->update(['user_id' => DB::raw('to_user_id')]);

        DB::table('notifications')
            ->whereNull('body')
            ->update(['body' => DB::raw('message')]);

        DB::table('notifications')
            ->where('status', 'read')
            ->whereNull('read_at')
            ->update(['read_at' => DB::raw('updated_at')]);

        $severityMap = [
            'storage_full' => 'danger',
            'subscription_expired' => 'danger',
            'account_suspended' => 'danger',
            'storage_95' => 'warning',
            'subscription_expiry_1d' => 'warning',
            'subscription_expiry_7d' => 'warning',
            'storage_80' => 'info',
            'account_reactivated' => 'success',
        ];

        foreach ($severityMap as $type => $severity) {
            DB::table('notifications')
                ->where('type', $type)
                ->whereNull('severity')
                ->update(['severity' => $severity]);
        }
    }

    public function down(): void
    {
        Schema::table('notifications', function (Blueprint $table): void {
            if (Schema::hasColumn('notifications', 'user_id')) {
                $table->dropConstrainedForeignId('user_id');
            }

            if (Schema::hasColumn('notifications', 'body')) {
                $table->dropColumn('body');
            }

            if (Schema::hasColumn('notifications', 'read_at')) {
                $table->dropColumn('read_at');
            }

            if (Schema::hasColumn('notifications', 'severity')) {
                $table->dropColumn('severity');
            }
        });
    }
};
