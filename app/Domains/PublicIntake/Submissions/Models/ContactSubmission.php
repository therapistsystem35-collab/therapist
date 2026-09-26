<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\Submissions\Models;

use App\Domains\PublicIntake\Submissions\Enums\ContactEnquiryType;
use Illuminate\Database\Eloquent\Model;

class ContactSubmission extends Model
{
    protected $fillable = [
        'name',
        'email',
        'phone',
        'phone_digits',
        'enquiry_type',
        'subject',
        'message',
        'ip_address',
        'user_agent',
        'submitted_at',
    ];

    protected function casts(): array
    {
        return [
            'enquiry_type' => ContactEnquiryType::class,
            'submitted_at' => 'immutable_datetime',
        ];
    }
}
