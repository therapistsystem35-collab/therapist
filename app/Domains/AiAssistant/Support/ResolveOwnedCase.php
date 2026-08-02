<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Support;

use App\Domains\Injuries\Models\Injury;

final class ResolveOwnedCase
{
    public function find(int $caseId, int $therapistId): ?Injury
    {
        if ($caseId <= 0 || $therapistId <= 0) {
            return null;
        }

        return Injury::query()
            ->whereKey($caseId)
            ->where('therapist_id', $therapistId)
            ->first();
    }
}
