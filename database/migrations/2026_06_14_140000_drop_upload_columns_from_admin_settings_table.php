<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @var list<string> */
    private const COLUMNS = [
        'max_upload_size',
        'allowed_file_types',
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
            if (! Schema::hasColumn('admin_settings', 'max_upload_size')) {
                $table->unsignedInteger('max_upload_size')->default(10)->after('maintenance_mode');
            }

            if (! Schema::hasColumn('admin_settings', 'allowed_file_types')) {
                $table->json('allowed_file_types')->nullable()->after('max_upload_size');
            }
        });
    }
};
