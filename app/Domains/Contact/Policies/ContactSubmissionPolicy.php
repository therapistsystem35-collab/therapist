<?php

declare(strict_types=1);

namespace App\Domains\Contact\Policies;

use App\Domains\Contact\Models\ContactSubmission;
use App\Domains\Users\Models\User;

final class ContactSubmissionPolicy
{
    public function view(User $user, ContactSubmission $contactSubmission): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, ContactSubmission $contactSubmission): bool
    {
        return $user->isAdmin();
    }
}
