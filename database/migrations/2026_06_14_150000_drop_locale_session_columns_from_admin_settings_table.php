<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @var list<string> */
    private const COLUMNS = [
        'time_zone',
        'session_timeout',
    ];

    public function up(): void
    {
        $columnsToDrop = array_values(array_filter(
            self::COLUMNS,
            static fn (string $column): bool => Schema::hasColumn('admin_settings', $column),
        ));

        if ($columnsToDrop === []) {
            return;
        }

        Schema::table('admin_settings', function (Blueprint $table) use ($columnsToDrop): void {
            $table->dropColumn($columnsToDrop);
        });
    }

    public function down(): void
    {
        Schema::table('admin_settings', function (Blueprint $table): void {
            if (! Schema::hasColumn('admin_settings', 'time_zone')) {
                $table->string('time_zone', 64)->default('UTC')->after('id');
            }

            if (! Schema::hasColumn('admin_settings', 'session_timeout')) {
                $table->unsignedInteger('session_timeout')->default(30)->after('time_zone');
            }
        });
    }
};
