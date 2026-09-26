<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Policies;

use App\Domains\Users\Models\User;

class CaseAgentBriefRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }
}
