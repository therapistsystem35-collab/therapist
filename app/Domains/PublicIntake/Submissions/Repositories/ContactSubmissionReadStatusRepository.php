<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\Submissions\Repositories;

use App\Domains\PublicIntake\Submissions\Models\ContactSubmission;

final class ContactSubmissionReadStatusRepository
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
