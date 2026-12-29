<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\ContactSubmissions;

use App\Core\Support\EncryptedId;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A contact form message in the list. */
#[MapOutputName(SnakeCaseMapper::class)]
final class ContactSubmissionRowData extends Data
{
    public function __construct(
        public string $id,
        public string $name,
        public string $enquiryType,
        public string $enquiryTypeBadgeVariant,
        public string $subject,
    ) {}

    /** @param  array<string, mixed>  $row  ContactSubmissionAdminService row */
    public static function forRow(array $row): self
    {
        return new self(
            id: EncryptedId::encode((int) $row['id']),
            name: (string) $row['name'],
            enquiryType: (string) $row['enquiry_type'],
            enquiryTypeBadgeVariant: (string) $row['enquiry_type_badge_variant'],
            subject: (string) $row['subject'],
        );
    }
}
