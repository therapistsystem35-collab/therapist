<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Policies;

use App\Core\AgenticAi\Models\CaseAgentBriefRequest;
use App\Domains\Users\Models\User;

class CaseAgentBriefRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, CaseAgentBriefRequest $request): bool
    {
        return $this->owns($user, $request);
    }

    public function create(User $user): bool
    {
        return $user->isPhysioTherapist();
    }

    private function owns(User $user, CaseAgentBriefRequest $request): bool
    {
        if (! $user->isPhysioTherapist()) {
            return false;
        }

        return (int) $request->therapist_id === (int) $user->id;
    }
}
