<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions\Patient;

use App\Domains\Patients\DTO\Patient\ReorderPinnedPatientsData;
use App\Domains\Patients\Exceptions\InvalidPinnedPatientOrderException;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Support\PatientPinOrder;

class ReorderPinnedPatientsAction
{
    public function execute(ReorderPinnedPatientsData $data): void
    {
        $orderedIds = array_values(array_unique(array_map(
            static fn (mixed $id): int => (int) $id,
            $data->orderedPatientIds,
        )));

        $currentIds = Patient::query()
            ->where('therapist_id', $data->therapistUserId)
            ->where('is_pinned', true)
            ->orderBy('pinned_position')
            ->orderBy('id')
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $currentSorted = $currentIds;
        sort($currentSorted);
        $orderedSorted = $orderedIds;
        sort($orderedSorted);

        if ($currentSorted !== $orderedSorted) {
            throw InvalidPinnedPatientOrderException::mismatch();
        }

        if ($orderedIds === $currentIds) {
            return;
        }

        PatientPinOrder::applyOrder($data->therapistUserId, $orderedIds);
    }
}
