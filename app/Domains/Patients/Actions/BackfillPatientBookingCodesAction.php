<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions;

use App\Domains\Patients\Interface\Services\IPatientBookingCodeGenerator;
use Illuminate\Support\Facades\DB;

/**
 * Gives every patient file without a booking code one (HUS-90), live and removed files alike. Only empty
 * values are written, through a guarded update that touches no other column (not even updated_at), so it
 * is safe to run again: a second run finds nothing to do.
 */
final class BackfillPatientBookingCodesAction
{
    private const int CHUNK = 500;

    public function __construct(private readonly IPatientBookingCodeGenerator $codes) {}

    /**
     * @return int how many files got a code
     */
    public function execute(): int
    {
        $filled = 0;

        DB::table('patients')
            ->where(static fn ($q) => $q->whereNull('booking_code')->orWhere('booking_code', ''))
            ->select(['id', 'therapist_id'])
            ->orderBy('id')
            ->chunkById(self::CHUNK, function ($rows) use (&$filled): void {
                foreach ($rows as $row) {
                    $filled += DB::table('patients')
                        ->where('id', $row->id)
                        ->where(static fn ($q) => $q->whereNull('booking_code')->orWhere('booking_code', ''))
                        ->update(['booking_code' => $this->codes->generateFor((int) $row->therapist_id)]);
                }
            });

        return $filled;
    }
}
