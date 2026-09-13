<?php

declare(strict_types=1);

namespace App\Domains\Contact\Services;

use App\Domains\Contact\DTO\ContactSubmissionData;
use App\Domains\Contact\Enums\ContactEnquiryType;
use App\Domains\Contact\Mail\ContactFormReceived;
use App\Domains\Contact\Repositories\ContactSubmissionRepository;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class ContactSubmissionService
{
    public function __construct(
        private readonly ContactSubmissionRepository $repository,
    ) {}

    public function submit(ContactSubmissionData $data): void
    {
        $submission = $this->repository->create($data);

        if ($data->enquiryType === ContactEnquiryType::WaitingList) {
            return;
        }

        try {
            Mail::to((string) config('contact.to_email'))
                ->send(new ContactFormReceived($data));
        } catch (Throwable $exception) {
            Log::error('contact.mail_delivery_failed', [
                'submission_id' => $submission->getKey(),
                'exception_type' => $exception::class,
                'mailer' => (string) config('mail.default'),
            ]);
        }
    }
}
