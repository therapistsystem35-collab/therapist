<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\Submissions\Services;

use App\Core\Render\Exceptions\RendererUnavailableException;
use App\Domains\PublicIntake\Submissions\DTO\ContactSubmissionData;
use App\Domains\PublicIntake\Submissions\Enums\ContactEnquiryType;
use App\Domains\PublicIntake\Submissions\Jobs\SendContactFormMailJob;
use App\Domains\PublicIntake\Submissions\Mail\ContactFormReceived;
use App\Domains\PublicIntake\Submissions\Repositories\ContactSubmissionRepository;
use App\Domains\PublicIntake\Submissions\Support\ContactUnviewedCountCache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class ContactSubmissionService
{
    public function __construct(
        private readonly ContactSubmissionRepository $repository,
    ) {}

    /**
     * Stores the enquiry and mails it inside the request. Only the insert may throw:
     * once the row exists, a cache, mail or dispatch failure is logged and the visitor still sees success.
     */
    public function submit(ContactSubmissionData $data): void
    {
        $submission = $this->repository->create($data);

        try {
            ContactUnviewedCountCache::forget();
        } catch (Throwable) {
            // The badge count is rebuilt on its own; the stored row is what matters.
        }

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

            if ($this->rendererWasUnavailable($exception)) {
                $this->retryLater((int) $submission->getKey());
            }
        }
    }

    /** The React mail renderer is down: let the queue deliver the mail once it is back. */
    private function retryLater(int $submissionId): void
    {
        try {
            SendContactFormMailJob::dispatch($submissionId)->afterCommit();
        } catch (Throwable $exception) {
            Log::error('contact.mail_retry_dispatch_failed', [
                'submission_id' => $submissionId,
                'exception_type' => $exception::class,
            ]);
        }
    }

    private function rendererWasUnavailable(Throwable $exception): bool
    {
        for ($current = $exception; $current !== null; $current = $current->getPrevious()) {
            if ($current instanceof RendererUnavailableException) {
                return true;
            }
        }

        return false;
    }
}
