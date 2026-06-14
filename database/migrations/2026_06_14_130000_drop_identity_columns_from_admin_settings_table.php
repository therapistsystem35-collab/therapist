<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @var list<string> */
    private const COLUMNS = [
        'system_name',
        'brand_logo_url',
        'primary_color',
        'email_signature',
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
            if (! Schema::hasColumn('admin_settings', 'system_name')) {
                $table->string('system_name', 120)->default('TheraLink')->after('id');
            }

            if (! Schema::hasColumn('admin_settings', 'brand_logo_url')) {
                $table->string('brand_logo_url', 2048)->nullable()->after('system_name');
            }

            if (! Schema::hasColumn('admin_settings', 'primary_color')) {
                $table->string('primary_color', 7)->default('#3e6ab3')->after('brand_logo_url');
            }

            if (! Schema::hasColumn('admin_settings', 'email_signature')) {
                $table->text('email_signature')->nullable()->after('maintenance_mode');
            }
        });
    }
};
