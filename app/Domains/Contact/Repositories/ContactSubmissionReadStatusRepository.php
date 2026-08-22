<?php

declare(strict_types=1);

namespace App\Domains\Contact\Repositories;

use App\Domains\Contact\Models\ContactSubmission;
use App\Domains\Contact\Repositories\Contracts\IContactSubmissionReadStatusRepository;

final class ContactSubmissionReadStatusRepository implements IContactSubmissionReadStatusRepository
{
    public function countUnviewed(): int
    {
        return ContactSubmission::query()
            ->whereNull('viewed_at')
            ->count();
    }

    public function markViewed(ContactSubmission $submission): void
    {
        if ($submission->getAttribute('viewed_at') !== null) {
            return;
        }

        $submission->forceFill([
            'viewed_at' => now(),
        ])->save();
    }
}
