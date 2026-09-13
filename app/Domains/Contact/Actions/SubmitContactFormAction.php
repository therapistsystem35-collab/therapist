<?php

declare(strict_types=1);

namespace App\Domains\Contact\Actions;

use App\Domains\Contact\DTO\ContactSubmissionData;
use App\Domains\Contact\Services\ContactSubmissionService;

final class SubmitContactFormAction
{
    public function __construct(
        private readonly ContactSubmissionService $service,
    ) {}

    public function execute(ContactSubmissionData $data): void
    {
        $this->service->submit($data);
    }
}
