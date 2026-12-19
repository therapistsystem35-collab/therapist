<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\Submissions\Enums;

enum ContactEnquiryType: string
{
    case RequestAccess = 'request_access';
    case PlansAndPricing = 'plans_and_pricing';
    case AccountHelp = 'account_help';
    case ProductQuestion = 'product_question';
    case PrivacyOrSecurity = 'privacy_or_security';
    case Feedback = 'feedback';
    // Retained for historical contact submissions and admin exports.
    case WaitingList = 'waiting_list';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::RequestAccess => 'Request access',
            self::PlansAndPricing => 'Plans and pricing',
            self::AccountHelp => 'Account help',
            self::ProductQuestion => 'Product question',
            self::PrivacyOrSecurity => 'Privacy or security',
            self::Feedback => 'Feedback',
            self::WaitingList => 'Waiting list',
            self::Other => 'Other',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function publicOptions(): array
    {
        $options = [];

        foreach (self::cases() as $type) {
            if ($type !== self::WaitingList) {
                $options[$type->value] = $type->label();
            }
        }

        return $options;
    }
}
