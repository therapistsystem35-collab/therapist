<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('patients', 'nationality')
            || ! Schema::hasColumn('patients', 'blood_type')
            || ! Schema::hasColumn('patients', 'address')) {
            return;
        }

        if (! Schema::hasColumn('users', 'nationality')
            || ! Schema::hasColumn('users', 'blood_type')
            || ! Schema::hasColumn('users', 'address')) {
            return;
        }

        $driver = DB::connection()->getDriverName();

        if ($driver === 'pgsql') {
            DB::statement(<<<'SQL'
                UPDATE users u
                SET nationality = sub.nationality
                FROM (
                    SELECT DISTINCT ON (p.user_id) p.user_id, p.nationality
                    FROM patients p
                    WHERE p.nationality IS NOT NULL
                      AND TRIM(p.nationality) <> ''
                    ORDER BY p.user_id, p.id
                ) sub
                WHERE u.id = sub.user_id
                  AND (u.nationality IS NULL OR TRIM(u.nationality) = '')
            SQL);

            DB::statement(<<<'SQL'
                UPDATE users u
                SET blood_type = sub.blood_type
                FROM (
                    SELECT DISTINCT ON (p.user_id) p.user_id, p.blood_type
                    FROM patients p
                    WHERE p.blood_type IS NOT NULL
                      AND TRIM(p.blood_type) <> ''
                    ORDER BY p.user_id, p.id
                ) sub
                WHERE u.id = sub.user_id
                  AND (u.blood_type IS NULL OR TRIM(u.blood_type) = '')
            SQL);

            DB::statement(<<<'SQL'
                UPDATE users u
                SET address = sub.address
                FROM (
                    SELECT DISTINCT ON (p.user_id) p.user_id, p.address
                    FROM patients p
                    WHERE p.address IS NOT NULL
                      AND TRIM(p.address) <> ''
                    ORDER BY p.user_id, p.id
                ) sub
                WHERE u.id = sub.user_id
                  AND (u.address IS NULL OR TRIM(u.address) = '')
            SQL);

            return;
        }

        $userIds = DB::table('patients')
            ->distinct()
            ->pluck('user_id');

        foreach ($userIds as $userId) {
            $rows = DB::table('patients')
                ->where('user_id', $userId)
                ->orderBy('id')
                ->get(['nationality', 'blood_type', 'address']);

            $updates = [];

            foreach (['nationality', 'blood_type', 'address'] as $field) {
                foreach ($rows as $row) {
                    $value = $row->{$field} ?? null;
                    $trimmed = trim((string) ($value ?? ''));

                    if ($trimmed !== '') {
                        $updates[$field] = $value;

                        break;
                    }
                }
            }

            if ($updates !== []) {
                DB::table('users')
                    ->where('id', $userId)
                    ->update($updates);
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('users', 'nationality')
            || ! Schema::hasColumn('users', 'blood_type')
            || ! Schema::hasColumn('users', 'address')) {
            return;
        }

        DB::table('users')->update([
            'nationality' => null,
            'blood_type' => null,
            'address' => null,
        ]);
    }
};
