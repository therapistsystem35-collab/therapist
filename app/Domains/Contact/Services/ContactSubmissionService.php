<?php

declare(strict_types=1);

namespace App\Domains\Contact\Services;

use App\Domains\Contact\DTOs\ContactSubmissionData;
use App\Domains\Contact\Mail\ContactFormReceived;
use App\Domains\Contact\Services\Contracts\IContactSubmissionService;
use Illuminate\Support\Facades\Mail;

class ContactSubmissionService implements IContactSubmissionService
{
    public function submit(ContactSubmissionData $data): void
    {
        Mail::to((string) config('contact.to_email'))
            ->send(new ContactFormReceived($data));
    }
}
