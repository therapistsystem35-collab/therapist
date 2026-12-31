<?php

declare(strict_types=1);

namespace App\Domains\Patients\Support;

use App\Domains\Patients\Models\Patient;
use App\Support\Database\IntCaseExpression;
use Illuminate\Support\Facades\DB;

/**
 * Keeps pinned_position contiguous (1..N) per therapist.
 */
final class PatientPinOrder
{
    public const MAX_PINNED = 10;

    public static function countForTherapist(int $therapistUserId): int
    {
        return (int) Patient::query()
            ->where('therapist_id', $therapistUserId)
            ->where('is_pinned', true)
            ->count();
    }

    public static function nextPosition(int $therapistUserId): int
    {
        $max = Patient::query()
            ->where('therapist_id', $therapistUserId)
            ->where('is_pinned', true)
            ->max('pinned_position');

        return ((int) $max) + 1;
    }

    /**
     * Clear pin flags on one patient, then re-number remaining pins.
     */
    public static function clearAndRecompact(Patient $patient): void
    {
        $therapistUserId = (int) $patient->therapist_id;

        DB::transaction(function () use ($patient, $therapistUserId): void {
            $patient->forceFill([
                'is_pinned' => false,
                'pinned_position' => null,
            ])->save();

            self::recompact($therapistUserId);
        });
    }

    /**
     * Re-number all pinned patients for a therapist to 1..N by current order.
     */
    public static function recompact(int $therapistUserId): void
    {
        DB::transaction(function () use ($therapistUserId): void {
            $ids = Patient::query()
                ->where('therapist_id', $therapistUserId)
                ->where('is_pinned', true)
                ->orderBy('pinned_position')
                ->orderBy('id')
                ->pluck('id')
                ->all();

            if ($ids === []) {
                return;
            }

            Patient::query()
                ->whereIn('id', $ids)
                ->update(['pinned_position' => null]);

            $positions = [];
            foreach (array_values($ids) as $index => $id) {
                $positions[(int) $id] = $index + 1;
            }

            Patient::query()
                ->whereIn('id', array_keys($positions))
                ->update(['pinned_position' => DB::raw(IntCaseExpression::sql('id', $positions))]);
        });
    }

    /**
     * @param  list<int>  $orderedPatientIds
     */
    public static function applyOrder(int $therapistUserId, array $orderedPatientIds): void
    {
        DB::transaction(function () use ($therapistUserId, $orderedPatientIds): void {
            Patient::query()
                ->where('therapist_id', $therapistUserId)
                ->where('is_pinned', true)
                ->whereIn('id', $orderedPatientIds)
                ->update(['pinned_position' => null]);

            // A repeated id keeps its last position, as the old one-UPDATE-per-row loop did.
            $positions = [];
            $position = 1;
            foreach ($orderedPatientIds as $patientId) {
                $positions[(int) $patientId] = $position;
                $position++;
            }

            if ($positions === []) {
                return;
            }

            // Positions were cleared above, so writing them all at once cannot hit the unique pin index.
            Patient::query()
                ->whereIn('id', array_keys($positions))
                ->where('therapist_id', $therapistUserId)
                ->where('is_pinned', true)
                ->update(['pinned_position' => DB::raw(IntCaseExpression::sql('id', $positions))]);
        });
    }
}
