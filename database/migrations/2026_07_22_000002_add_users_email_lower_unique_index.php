<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

return new class extends Migration
{
    public function up(): void
    {
        $duplicates = DB::select(
            <<<'SQL'
            SELECT LOWER(email) AS normalized_email,
                   array_agg(id ORDER BY id) AS user_ids,
                   array_agg(email ORDER BY id) AS emails
            FROM users
            WHERE email IS NOT NULL
              AND TRIM(email) <> ''
            GROUP BY LOWER(email)
            HAVING COUNT(*) > 1
            SQL
        );

        if ($duplicates !== []) {
            $payload = array_map(static fn (object $row): array => [
                'normalized_email' => $row->normalized_email,
                'user_ids' => $row->user_ids,
                'emails' => $row->emails,
            ], $duplicates);

            Log::warning('users.email case-variant duplicates must be resolved manually before index creation', [
                'duplicates' => $payload,
            ]);

            throw new RuntimeException(
                'Cannot create users_email_lower_unique: case-variant duplicate emails exist. '
                .json_encode($payload, JSON_THROW_ON_ERROR),
            );
        }

        DB::statement('CREATE UNIQUE INDEX users_email_lower_unique ON users (LOWER(email))');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS users_email_lower_unique');
    }
};
