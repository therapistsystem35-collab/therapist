<?php

declare(strict_types=1);

namespace App\Domains\Contact\Services;

use App\Domains\Contact\DTOs\ContactSubmissionData;
use App\Domains\Contact\Mail\ContactFormReceived;
use App\Domains\Contact\Models\ContactSubmission;
use App\Domains\Contact\Repositories\Contracts\IContactSubmissionRepository;
use App\Domains\Contact\Services\Contracts\IContactSubmissionService;
use Illuminate\Support\Facades\Mail;

class ContactSubmissionService implements IContactSubmissionService
{
    public function __construct(
        private readonly IContactSubmissionRepository $repository,
    ) {}

    public function submit(ContactSubmissionData $data): ContactSubmission
    {
        $submission = $this->repository->create($data);

        $inbox = config('theralink.contact.inbox_address');

        if (is_string($inbox) && $inbox !== '') {
            Mail::to($inbox)->send(new ContactFormReceived($submission));
        }

        return $submission;
    }
}
