<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\ContactSubmissions;

use App\Core\Support\EncryptedId;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One contact submission in full (ContactSubmissionAdminService::findPresented).
 */
final class ContactSubmissionDetailResource extends JsonResource
{
    /**
     * @return array<string, string>
     */
    public function toArray(Request $request): array
    {
        /** @var array<string, mixed> $row */
        $row = $this->resource;

        return [
            'id' => EncryptedId::encode((int) $row['id']),
            'name' => (string) $row['name'],
            'email' => (string) $row['email'],
            'phone' => (string) $row['phone'],
            'enquiry_type' => (string) $row['enquiry_type'],
            'enquiry_type_badge_variant' => (string) $row['enquiry_type_badge_variant'],
            'subject' => (string) $row['subject'],
            'message' => (string) $row['message'],
            'ip_address' => (string) $row['ip_address'],
            'user_agent' => (string) $row['user_agent'],
            'submitted_at' => (string) $row['submitted_at'],
        ];
    }
}
