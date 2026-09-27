<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Concerns;

use App\Domains\Injuries\Models\Injury;

trait GuardsClosedPhysioCase
{
    abstract public function getCaseProperty(): ?Injury;

    protected function isCaseClosed(): bool
    {
        $case = $this->case;

        return $case !== null && $case->status === 'closed';
    }

    protected function assertCaseOpenForMutation(string $message = 'This case is closed. Reopen the case to make changes.'): bool
    {
        if (! $this->isCaseClosed()) {
            return true;
        }

        $this->notifyError($message);

        return false;
    }
}
