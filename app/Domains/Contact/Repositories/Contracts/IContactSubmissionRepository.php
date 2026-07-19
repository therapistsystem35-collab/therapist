<?php

declare(strict_types=1);

namespace App\Domains\Contact\Repositories\Contracts;

use App\Domains\Contact\DTOs\ContactSubmissionData;
use App\Domains\Contact\Models\ContactSubmission;

interface IContactSubmissionRepository
{
    public function create(ContactSubmissionData $data): ContactSubmission;
}
