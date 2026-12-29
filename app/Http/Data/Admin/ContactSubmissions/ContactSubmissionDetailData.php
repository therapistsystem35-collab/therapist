<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\ContactSubmissions;

use App\Core\Support\EncryptedId;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** GET /api/admin/contact-submissions/{submission}: one contact form message (opening it marks it viewed). */
#[MapOutputName(SnakeCaseMapper::class)]
final class ContactSubmissionDetailData extends Data
{
    public function __construct(
        public string $id,
        public string $name,
        public string $email,
        public string $phone,
        public string $enquiryType,
        public string $enquiryTypeBadgeVariant,
        public string $subject,
        public string $message,
        public string $ipAddress,
        public string $userAgent,
        public string $submittedAt,
    ) {}

    /** @param  array<string, mixed>  $row  ContactSubmissionAdminService::findPresented() */
    public static function forRow(array $row): self
    {
        return new self(
            id: EncryptedId::encode((int) $row['id']),
            name: (string) $row['name'],
            email: (string) $row['email'],
            phone: (string) $row['phone'],
            enquiryType: (string) $row['enquiry_type'],
            enquiryTypeBadgeVariant: (string) $row['enquiry_type_badge_variant'],
            subject: (string) $row['subject'],
            message: (string) $row['message'],
            ipAddress: (string) $row['ip_address'],
            userAgent: (string) $row['user_agent'],
            submittedAt: (string) $row['submitted_at'],
        );
    }
}
