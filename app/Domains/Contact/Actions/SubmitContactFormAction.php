<?php

declare(strict_types=1);

namespace App\Domains\Contact\Actions;

use App\Domains\Contact\DTOs\ContactSubmissionData;
use App\Domains\Contact\Services\Contracts\IContactSubmissionService;

final class SubmitContactFormAction
{
    public function __construct(
        private readonly IContactSubmissionService $service,
    ) {}

    public function execute(ContactSubmissionData $data): void
    {
        $this->service->submit($data);
    }
}
