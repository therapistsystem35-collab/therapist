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
        Schema::table('waiting_list_entries', function (Blueprint $table): void {
            $table->string('phone_digits', 30)->nullable();
        });

        $rows = DB::table('waiting_list_entries')->orderBy('id')->get(['id', 'phone']);
        foreach ($rows as $row) {
            $digits = preg_replace('/\D+/', '', (string) $row->phone) ?? '';
            DB::table('waiting_list_entries')
                ->where('id', $row->id)
                ->update(['phone_digits' => $digits !== '' ? $digits : null]);
        }

        // Keep the earliest row for each colliding phone / email / IP before unique indexes.
        $this->deleteDuplicateRows(
            'SELECT MIN(id) AS keep_id FROM waiting_list_entries WHERE phone_digits IS NOT NULL GROUP BY phone_digits HAVING COUNT(*) > 1',
            'phone_digits',
        );
        $this->deleteDuplicateRows(
            'SELECT MIN(id) AS keep_id FROM waiting_list_entries WHERE email IS NOT NULL GROUP BY email HAVING COUNT(*) > 1',
            'email',
        );
        $this->deleteDuplicateRows(
            'SELECT MIN(id) AS keep_id FROM waiting_list_entries WHERE ip_address IS NOT NULL GROUP BY ip_address HAVING COUNT(*) > 1',
            'ip_address',
        );

        Schema::table('waiting_list_entries', function (Blueprint $table): void {
            $table->unique('phone_digits');
        });

        DB::statement('CREATE UNIQUE INDEX waiting_list_entries_email_unique ON waiting_list_entries (email) WHERE email IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX waiting_list_entries_ip_address_unique ON waiting_list_entries (ip_address) WHERE ip_address IS NOT NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS waiting_list_entries_email_unique');
        DB::statement('DROP INDEX IF EXISTS waiting_list_entries_ip_address_unique');

        Schema::table('waiting_list_entries', function (Blueprint $table): void {
            $table->dropUnique(['phone_digits']);
            $table->dropColumn('phone_digits');
        });
    }

    private function deleteDuplicateRows(string $keepersSql, string $column): void
    {
        $keepers = DB::select($keepersSql);
        foreach ($keepers as $keeper) {
            $keepId = (int) $keeper->keep_id;
            $value = DB::table('waiting_list_entries')->where('id', $keepId)->value($column);
            DB::table('waiting_list_entries')
                ->where($column, $value)
                ->where('id', '!=', $keepId)
                ->delete();
        }
    }
};
