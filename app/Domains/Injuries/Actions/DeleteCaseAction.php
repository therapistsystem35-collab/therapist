<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Actions;

use App\Domains\Injuries\Models\Injury;

class DeleteCaseAction
{
    public function execute(int $caseId): void
    {
        $injury = Injury::query()->findOrFail($caseId);

        $injury->documents()->delete();

        $injury->workoutSessions()->each(function ($session): void {
            $session->exercises()->detach();
            $session->delete();
        });

        $injury->delete();
    }
}
