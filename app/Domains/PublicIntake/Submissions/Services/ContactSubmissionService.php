<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\Submissions\Services;

use App\Domains\PublicIntake\Submissions\DTO\ContactSubmissionData;
use App\Domains\PublicIntake\Submissions\Enums\ContactEnquiryType;
use App\Domains\PublicIntake\Submissions\Jobs\SendContactFormMailJob;
use App\Domains\PublicIntake\Submissions\Repositories\ContactSubmissionRepository;
use App\Domains\PublicIntake\Submissions\Support\ContactUnviewedCountCache;

class ContactSubmissionService
{
    public function __construct(
        private readonly ContactSubmissionRepository $repository,
    ) {}

    public function submit(ContactSubmissionData $data): void
    {
        $submission = $this->repository->create($data);
        ContactUnviewedCountCache::forget();

        if ($data->enquiryType === ContactEnquiryType::WaitingList) {
            return;
        }

        SendContactFormMailJob::dispatch((int) $submission->getKey())->afterCommit();
    }
}
