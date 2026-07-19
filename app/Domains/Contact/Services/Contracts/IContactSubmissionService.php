<?php

declare(strict_types=1);

namespace App\Domains\Contact\Services\Contracts;

use App\Domains\Contact\DTOs\ContactSubmissionData;

interface IContactSubmissionService
{
    public function submit(ContactSubmissionData $data): void;
}
