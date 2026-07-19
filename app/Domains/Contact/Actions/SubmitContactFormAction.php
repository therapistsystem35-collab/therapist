<?php

declare(strict_types=1);

namespace App\Domains\Contact\Actions;

use App\Domains\Contact\DTOs\ContactSubmissionData;
use App\Domains\Contact\Models\ContactSubmission;
use App\Domains\Contact\Services\Contracts\IContactSubmissionService;

final class SubmitContactFormAction
{
    public function __construct(
        private readonly IContactSubmissionService $service,
    ) {}

    public function execute(ContactSubmissionData $data): ContactSubmission
    {
        return $this->service->submit($data);
    }
}
