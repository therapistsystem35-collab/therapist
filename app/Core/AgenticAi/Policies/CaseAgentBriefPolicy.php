<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Policies;

use App\Core\AgenticAi\Models\CaseAgentBrief;
use App\Domains\Users\Models\User;

class CaseAgentBriefPolicy
{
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

        return (int) $brief->therapist_id === (int) $user->id;
    }
}
