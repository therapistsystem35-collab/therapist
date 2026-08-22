<?php

declare(strict_types=1);

namespace App\Domains\Contact\Repositories\Contracts;

use App\Domains\Contact\Models\ContactSubmission;

interface IContactSubmissionReadStatusRepository
{
    public function countUnviewed(): int;

    public function markViewed(ContactSubmission $submission): void;
}
