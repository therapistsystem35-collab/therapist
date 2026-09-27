<?php

declare(strict_types=1);

namespace App\Domains\Patients\Repositories;

use Illuminate\Support\Facades\DB;

class PatientFileNoRepository
{
    /**
     * SQL `hashtext()` key for {@see acquireFileNoGenerationLock()}.
     * Must stay in sync with any lock-held proof tests.
     */
    public const FILE_NO_GENERATION_LOCK_KEY = 'patients_file_no_generation';

    public function acquireFileNoGenerationLock(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        // Key derived in SQL (hashtext) — never PHP crc32 — so app and tests share one keyspace.
        DB::statement("SELECT pg_advisory_xact_lock(hashtext('patients_file_no_generation'))");
    }

    public function generateFileNo(): string
    {
        $baseQuery = fn () => DB::table('patients')->where('file_no', 'like', 'P-%');

        $latest = match (DB::connection()->getDriverName()) {
            'pgsql' => $baseQuery()
                ->orderByRaw('CAST(SUBSTRING(file_no FROM 3) AS INTEGER) DESC')
                ->value('file_no'),
            default => $baseQuery()
                ->orderByRaw('CAST(SUBSTR(file_no, 3) AS INTEGER) DESC')
                ->value('file_no'),
        };

        if (blank($latest)) {
            return 'P-0001';
        }

        $number = (int) substr((string) $latest, 2);
        $next = $number + 1;

        return 'P-'.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }
}
