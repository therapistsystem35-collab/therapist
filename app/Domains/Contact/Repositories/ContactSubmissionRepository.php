<?php

declare(strict_types=1);

namespace App\Domains\Contact\Repositories;

use App\Domains\Contact\DTOs\ContactSubmissionData;
use App\Domains\Contact\Models\ContactSubmission;
use App\Domains\Contact\Repositories\Contracts\IContactSubmissionRepository;

class ContactSubmissionRepository implements IContactSubmissionRepository
{
    public function create(ContactSubmissionData $data): ContactSubmission
    {
        return ContactSubmission::create([
            'name' => $data->name,
            'email' => $data->email,
            'phone' => $data->phone,
            'subject' => $data->subject,
            'message' => $data->message,
            'ip_address' => $data->ipAddress,
            'user_agent' => $data->userAgent,
        ]);
    }
}
