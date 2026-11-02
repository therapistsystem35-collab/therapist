<?php

declare(strict_types=1);

use App\Domains\Storage\Support\PatientDocumentStorage;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The day/week/month appointment PDF exports are retired and their PhysioExportType cases are gone.
 * A row still holding one of those values cannot be hydrated, so the expiry and stuck-export sweeps
 * would throw on it. Files are deleted best-effort; the rows go either way.
 */
return new class extends Migration
{
    private const RETIRED_TYPES = [
        'appointments_day_pdf',
        'appointments_week_pdf',
        'appointments_month_pdf',
    ];

    public function up(): void
    {
        $rows = DB::table('physio_export_requests')
            ->whereIn('export_type', self::RETIRED_TYPES)
            ->get(['id', 'r2_path']);

        foreach ($rows as $row) {
            if ($row->r2_path === null) {
                continue;
            }

            try {
                PatientDocumentStorage::disk()->delete($row->r2_path);
            } catch (Throwable $exception) {
                Log::warning('Retired appointment PDF export file could not be deleted.', [
                    'physio_export_request_id' => $row->id,
                    'exception_class' => $exception::class,
                ]);
            }
        }

        $deleted = DB::table('physio_export_requests')
            ->whereIn('export_type', self::RETIRED_TYPES)
            ->delete();

        Log::info('Retired appointment PDF export requests deleted.', ['count' => $deleted]);
    }

    public function down(): void
    {
        // Irreversible: the export types no longer exist.
    }
};
