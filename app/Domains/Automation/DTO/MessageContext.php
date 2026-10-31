<?php

declare(strict_types=1);

namespace App\Domains\Automation\DTO;

/**
 * What a message is about, stored next to the provider message id so a later delivery status
 * can be traced back (for example a failed reminder).
 */
final readonly class MessageContext
{
    public const string APPOINTMENT = 'appointment';

    public const string BOOKING_REQUEST = 'booking_request';

    public const string USER = 'user';

    public function __construct(
        public string $type,
        public int $id,
    ) {}
}
