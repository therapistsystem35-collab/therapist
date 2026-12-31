<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\Submissions\Services;

use App\Domains\PublicIntake\Submissions\DTO\ContactSubmissionData;
use App\Domains\PublicIntake\Submissions\Jobs\SendContactFormMailJob;
use App\Domains\PublicIntake\Submissions\Repositories\ContactSubmissionRepository;
use App\Domains\PublicIntake\Submissions\Support\ContactUnviewedCountCache;
use Illuminate\Support\Facades\Log;
use Throwable;

class ContactSubmissionService
{
    public function __construct(
        private readonly ContactSubmissionRepository $repository,
    ) {}

    /**
     * Stores the enquiry and hands the team mail to the queue, so the visitor never waits on the
     * mail renderer or SMTP. Only the insert may throw: once the row exists, a cache or dispatch
     * failure is logged and the visitor still sees success. The job retries and logs
     * `contact.mail_delivery_failed` when delivery finally fails.
     */
    public function submit(ContactSubmissionData $data): void
    {
        $submission = $this->repository->create($data);

        try {
            ContactUnviewedCountCache::forget();
        } catch (Throwable) {
            // The badge count is rebuilt on its own; the stored row is what matters.
        }

        try {
            SendContactFormMailJob::dispatch((int) $submission->getKey())->afterCommit();
        } catch (Throwable $exception) {
            Log::error('contact.mail_dispatch_failed', [
                'submission_id' => $submission->getKey(),
                'exception_type' => $exception::class,
            ]);
        }
    }
}
