<?php

declare(strict_types=1);

namespace App\Domains\Contact\Actions;

use App\Domains\Contact\DTO\ContactSubmissionData;
use App\Domains\Contact\Mail\ContactSubmissionMail;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

final class SendContactSubmissionAction
{
    public function execute(ContactSubmissionData $data): void
    {
        $inbox = trim((string) config('theralink.contact_inbox'));

        if ($inbox === '' || filter_var($inbox, FILTER_VALIDATE_EMAIL) === false) {
            throw new RuntimeException('Contact inbox address is not configured.');
        }

        Mail::to($inbox)->send(new ContactSubmissionMail($data));
    }
}
