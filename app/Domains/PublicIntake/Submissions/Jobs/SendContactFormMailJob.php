<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\Submissions\Jobs;

use App\Core\Logging\LogRedactor;
use App\Domains\PublicIntake\Submissions\DTO\ContactSubmissionData;
use App\Domains\PublicIntake\Submissions\Enums\ContactEnquiryType;
use App\Domains\PublicIntake\Submissions\Mail\ContactFormReceived;
use App\Domains\PublicIntake\Submissions\Models\ContactSubmission;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

final class SendContactFormMailJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public int $timeout = 60;

    /** @return list<int> */
    public function backoff(): array
    {
        return [30, 120];
    }

    public function __construct(
        public readonly int $submissionId,
    ) {}

    public function handle(): void
    {
        $submission = ContactSubmission::query()->find($this->submissionId);

        if ($submission === null) {
            return;
        }

        if ($submission->enquiry_type === ContactEnquiryType::WaitingList) {
            return;
        }

        $data = new ContactSubmissionData(
            name: (string) $submission->name,
            email: (string) $submission->email,
            phone: $submission->phone !== null ? (string) $submission->phone : null,
            enquiryType: $submission->enquiry_type,
            subject: (string) $submission->subject,
            message: (string) $submission->message,
            submittedAt: $submission->submitted_at instanceof CarbonImmutable
                ? $submission->submitted_at
                : CarbonImmutable::parse((string) $submission->submitted_at),
            ipAddress: $submission->ip_address !== null ? (string) $submission->ip_address : null,
            userAgent: $submission->user_agent !== null ? (string) $submission->user_agent : null,
        );

        Mail::to((string) config('contact.to_email'))
            ->send(new ContactFormReceived($data));
    }

    public function failed(Throwable $exception): void
    {
        try {
            Log::error('contact.mail_delivery_failed', [
                'submission_id' => $this->submissionId,
                'exception_type' => $exception::class,
                'error' => LogRedactor::maskSensitiveSubstrings($exception->getMessage()),
                'mailer' => (string) config('mail.default'),
            ]);
        } catch (Throwable) {
            // Logging must never escape the failed-job boundary.
        }
    }
}
