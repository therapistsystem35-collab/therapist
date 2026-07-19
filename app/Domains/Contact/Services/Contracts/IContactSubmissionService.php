<?php

declare(strict_types=1);

namespace App\Domains\Contact\Services\Contracts;

use App\Domains\Contact\DTOs\ContactSubmissionData;
use App\Domains\Contact\Models\ContactSubmission;

interface IContactSubmissionService
{
    public function submit(ContactSubmissionData $data): ContactSubmission;
}
