<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Policies;

use App\Core\AgenticAi\Models\CaseAgentBrief;
use App\Core\AgenticAi\Services\CaseAgentCaseAccess;
use App\Domains\Users\Models\User;

class CaseAgentBriefPolicy
{
    public function __construct(
        private readonly CaseAgentCaseAccess $caseAccess,
    ) {}

    public function view(User $user, CaseAgentBrief $brief): bool
    {
        return $this->owns($user, $brief);
    }

    public function create(User $user): bool
    {
        return $user->isPhysioTherapist();
    }

    public function update(User $user, CaseAgentBrief $brief): bool
    {
        return $this->owns($user, $brief);
    }

    public function delete(User $user, CaseAgentBrief $brief): bool
    {
        return $this->owns($user, $brief);
    }

    private function owns(User $user, CaseAgentBrief $brief): bool
    {
        if (! $user->isPhysioTherapist()) {
            return false;
        }

        if ((int) $brief->therapist_id !== (int) $user->id) {
            return false;
        }

        return $this->caseAccess->find(
            (int) $brief->patient_id,
            (int) $brief->injury_id,
            (int) $user->id,
        ) !== null;
    }
}
