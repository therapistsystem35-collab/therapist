<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Support;

use App\Domains\Automation\Support\WhatsAppRecipientNumber;
use App\Domains\PublicIntake\TherapistLeads\Models\TherapistLead;

/**
 * Contact links for a lead row. Every URL is built here, server side, and only for safe schemes.
 * A landline (or any number WhatsApp cannot reach) gets no WhatsApp link; the phone still shows.
 */
final class TherapistLeadContactLinks
{
    public function __construct(
        private readonly WhatsAppRecipientNumber $recipientNumber,
    ) {}

    public function whatsappUrl(TherapistLead $lead): ?string
    {
        $phone = $lead->phone;

        if ($phone === null || trim($phone) === '') {
            return null;
        }

        $e164 = $this->recipientNumber->toE164($phone);

        return $e164 === null ? null : 'https://wa.me/'.ltrim($e164, '+');
    }

    public function instagramUrl(TherapistLead $lead): ?string
    {
        $handle = TherapistLeadInstagramHandle::normalize($lead->instagram_handle);

        return $handle === null ? null : TherapistLeadInstagramHandle::profileUrl($handle);
    }

    /**
     * mailto: link, only for a stored address that is still valid.
     */
    public function emailUrl(TherapistLead $lead): ?string
    {
        $email = TherapistLeadEmail::normalize($lead->email);

        return $email === null ? null : TherapistLeadEmail::mailtoUrl($email);
    }

    /**
     * tel: link, only for a stored phone in E.164 form (a leading + and digits). Landlines get one too.
     */
    public function telUrl(TherapistLead $lead): ?string
    {
        $phone = trim((string) $lead->phone);

        return preg_match('/^\+[1-9]\d{6,14}$/', $phone) === 1 ? 'tel:'.$phone : null;
    }

    public function websiteUrl(TherapistLead $lead): ?string
    {
        return TherapistLeadWebsite::normalize($lead->website);
    }
}
