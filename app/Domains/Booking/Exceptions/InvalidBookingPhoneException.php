<?php

declare(strict_types=1);

namespace App\Domains\Booking\Exceptions;

use InvalidArgumentException;

/**
 * The message never contains the number itself.
 */
final class InvalidBookingPhoneException extends InvalidArgumentException
{
    public const string INVALID = 'invalid';

    public const string COUNTRY_NOT_ALLOWED = 'country_not_allowed';

    public const string NOT_MOBILE = 'not_mobile';

    public function __construct(public readonly string $reason)
    {
        parent::__construct(match ($reason) {
            self::COUNTRY_NOT_ALLOWED => 'Online booking does not accept phone numbers from this country.',
            self::NOT_MOBILE => 'Enter a mobile number that can receive WhatsApp messages.',
            default => 'Enter a valid mobile number.',
        });
    }
}
