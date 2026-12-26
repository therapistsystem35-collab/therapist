<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\ContactSubmissions;

use App\Core\Support\EncryptedId;
use App\Domains\PublicIntake\Submissions\Enums\ContactEnquiryType;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One row of the admin contact submissions table (a ContactSubmissionAdminService row). Contact details
 * and the message stay on the detail answer.
 */
final class ContactSubmissionRowResource extends JsonResource
{
    /**
     * @return array{id: string, name: string, enquiry_type: string, enquiry_type_badge_variant: string, subject: string}
     */
    public function toArray(Request $request): array
    {
        /** @var array<string, mixed> $row */
        $row = $this->resource;

        return [
            'id' => EncryptedId::encode((int) $row['id']),
            'name' => (string) $row['name'],
            'enquiry_type' => (string) $row['enquiry_type'],
            'enquiry_type_badge_variant' => (string) $row['enquiry_type_badge_variant'],
            'subject' => (string) $row['subject'],
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function enquiryTypes(): array
    {
        return array_map(
            static fn (ContactEnquiryType $type): array => ['value' => $type->value, 'label' => $type->label()],
            ContactEnquiryType::cases(),
        );
    }
}
