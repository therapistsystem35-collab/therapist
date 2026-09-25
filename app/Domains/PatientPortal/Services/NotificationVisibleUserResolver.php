<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Services;

use App\Domains\PatientPortal\Interface\Services\INotificationVisibleUserResolver;
use App\Domains\Patients\Models\GuardianPatient;

final class NotificationVisibleUserResolver implements INotificationVisibleUserResolver
{
    /**
     * @return list<int>
     */
    public function resolveForUser(int $userId): array
    {
        $wardUserIds = GuardianPatient::query()
            ->active()
            ->with('patient:id,user_id')
            ->where('guardian_user_id', $userId)
            ->get()
            ->pluck('patient.user_id')
            ->filter()
            ->map(fn ($id): int => (int) $id)
            ->all();

        return collect([$userId, ...$wardUserIds])
            ->unique()
            ->values()
            ->all();
    }
}
