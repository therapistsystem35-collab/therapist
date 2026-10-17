<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The blog tables were created with timestamptz while the rest of the application uses plain
 * timestamps. Laravel writes local (Asia/Beirut) wall-clock strings, and the PostgreSQL session
 * runs in UTC, so every timestamptz value was stored three hours off and read back as UTC.
 * Converting to plain timestamps (wall-clock, as everywhere else) makes reads match writes.
 */
return new class extends Migration
{
    private const COLUMNS = [
        'blog_categories' => ['created_at', 'updated_at'],
        'blog_posts' => ['published_at', 'content_updated_at', 'created_at', 'updated_at'],
        'blog_post_images' => ['created_at', 'updated_at'],
    ];

    public function up(): void
    {
        $this->convert('timestamp(0) without time zone', 'timestamp without time zone', 'timestamp with time zone', "AT TIME ZONE 'UTC'");
    }

    public function down(): void
    {
        $this->convert('timestamp(0) with time zone', 'timestamp with time zone', 'timestamp without time zone', "AT TIME ZONE 'UTC'");
    }

    private function convert(string $targetType, string $targetDataType, string $currentDataType, string $using): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach ($columns as $column) {
                $dataType = DB::table('information_schema.columns')
                    ->where('table_schema', 'public')->where('table_name', $table)->where('column_name', $column)
                    ->value('data_type');
                if ($dataType !== $currentDataType) {
                    continue; // already converted
                }
                DB::statement(sprintf('ALTER TABLE "%s" ALTER COLUMN "%s" TYPE %s USING "%s" %s', $table, $column, $targetType, $column, $using));
            }
        }
    }
};
