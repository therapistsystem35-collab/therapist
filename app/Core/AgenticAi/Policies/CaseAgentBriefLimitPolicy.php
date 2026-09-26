<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Policies;

use App\Core\AgenticAi\Models\CaseAgentBriefLimit;
use App\Domains\Users\Models\User;

class CaseAgentBriefLimitPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, CaseAgentBriefLimit $limit): bool
    {
        return $user->isAdmin();
    }
}
