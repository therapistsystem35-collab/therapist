<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\Submissions\Support;

use App\Domains\Patients\Support\PhoneDisplayFormatter;
use App\Domains\PublicIntake\Submissions\Enums\ContactEnquiryType;
use App\Domains\PublicIntake\Submissions\Models\ContactSubmission;
use Illuminate\Support\Str;

final class ContactSubmissionRowPresenter
{
    private const int MESSAGE_PREVIEW_LENGTH = 120;

    private const int USER_AGENT_PREVIEW_LENGTH = 70;

    /**
     * @return array<string, mixed>
     */
    public static function present(ContactSubmission $submission): array
    {
        $message = trim((string) $submission->message);
        $userAgent = trim((string) ($submission->user_agent ?? ''));
        $submittedAt = $submission->submitted_at ?? $submission->created_at;
        $enquiryType = $submission->enquiry_type;

        $resolvedEnquiryType = $enquiryType instanceof ContactEnquiryType ? $enquiryType : null;

        return [
            'id' => (int) $submission->getKey(),
            'name' => (string) $submission->name,
            'email' => (string) $submission->email,
            'phone' => filled($submission->phone)
                ? app(PhoneDisplayFormatter::class)->format((string) $submission->phone)
                : '—',
            'enquiry_type' => $resolvedEnquiryType?->label() ?? '—',
            'enquiry_type_badge_variant' => ContactEnquiryTypeBadgeVariant::for($resolvedEnquiryType),
            'subject' => (string) $submission->subject,
            'message' => $message,
            'message_preview' => Str::limit($message, self::MESSAGE_PREVIEW_LENGTH),
            'message_is_truncated' => Str::length($message) > self::MESSAGE_PREVIEW_LENGTH,
            'ip_address' => filled($submission->ip_address) ? (string) $submission->ip_address : '—',
            'user_agent' => $userAgent !== '' ? $userAgent : '—',
            'user_agent_preview' => $userAgent !== ''
                ? Str::limit($userAgent, self::USER_AGENT_PREVIEW_LENGTH)
                : '—',
            'user_agent_is_truncated' => Str::length($userAgent) > self::USER_AGENT_PREVIEW_LENGTH,
            'submitted_at' => $submittedAt?->format('Y-m-d H:i') ?? '—',
        ];
    }
}
