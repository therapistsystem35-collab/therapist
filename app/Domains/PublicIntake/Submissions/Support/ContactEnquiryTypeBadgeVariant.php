<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\Submissions\Support;

use App\Domains\PublicIntake\Submissions\Enums\ContactEnquiryType;

/**
 * Maps enquiry types to scoped CSS badge modifier suffixes for the admin list + detail modal.
 *
 * Token families only: Medical Blue (#3E6AB3), Healing Green (#4CAF93), amber, slate, neutral.
 */
final class ContactEnquiryTypeBadgeVariant
{
    public static function for(?ContactEnquiryType $type): string
    {
        if ($type === null) {
            return 'neutral';
        }

        return match ($type) {
            ContactEnquiryType::RequestAccess => 'primary',
            ContactEnquiryType::PlansAndPricing => 'success',
            ContactEnquiryType::AccountHelp => 'warning',
            ContactEnquiryType::ProductQuestion => 'info',
            ContactEnquiryType::PrivacyOrSecurity => 'danger',
            ContactEnquiryType::Feedback => 'neutral',
            ContactEnquiryType::WaitingList => 'primary',
            ContactEnquiryType::Other => 'muted',
        };
    }
}
