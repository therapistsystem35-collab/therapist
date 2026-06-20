<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @var list<string> */
    private const COLUMNS = [
        'currency',
        'billing_cycle',
        'max_documents',
        'max_templates',
        'max_workout_sessions_per_month',
        'sort_order',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('subscription_plans')) {
            return;
        }

        $columnsToDrop = array_values(array_filter(
            self::COLUMNS,
            static fn (string $column): bool => Schema::hasColumn('subscription_plans', $column),
        ));

        if ($columnsToDrop === []) {
            return;
        }

        Schema::table('subscription_plans', function (Blueprint $table) use ($columnsToDrop): void {
            $table->dropColumn($columnsToDrop);
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('subscription_plans')) {
            return;
        }

        Schema::table('subscription_plans', function (Blueprint $table): void {
            if (! Schema::hasColumn('subscription_plans', 'currency')) {
                $table->string('currency', 3)->default('USD')->after('price');
            }

            if (! Schema::hasColumn('subscription_plans', 'billing_cycle')) {
                $table->enum('billing_cycle', ['monthly', 'quarterly', 'yearly'])->after('currency');
            }

            if (! Schema::hasColumn('subscription_plans', 'max_documents')) {
                $table->unsignedInteger('max_documents')->default(1000)->after('max_patients');
            }

            if (! Schema::hasColumn('subscription_plans', 'max_templates')) {
                $table->unsignedInteger('max_templates')->default(20)->after('max_documents');
            }

            if (! Schema::hasColumn('subscription_plans', 'max_workout_sessions_per_month')) {
                $table->unsignedInteger('max_workout_sessions_per_month')->default(1000)->after('max_storage_mb');
            }

            if (! Schema::hasColumn('subscription_plans', 'sort_order')) {
                $table->unsignedInteger('sort_order')->default(0)->after('is_active');
            }
        });
    }
};
