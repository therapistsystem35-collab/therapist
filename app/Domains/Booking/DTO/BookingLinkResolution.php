<?php

declare(strict_types=1);

namespace App\Domains\Booking\DTO;

use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Users\Models\User;

/**
 * What a public slug points at (spec 5.3, 7.1, edges 25 and 26).
 */
final readonly class BookingLinkResolution
{
    /** The link works and the therapist is taking online bookings. */
    public const string ACTIVE = 'active';

    /** A retired slug that redirects to the current one (301). */
    public const string REDIRECT = 'redirect';

    /** Reset link, unknown slug, or anything else that is not a link: one page for all of them. */
    public const string INACTIVE = 'inactive';

    /** A real link whose therapist is not taking online bookings right now. */
    public const string CLOSED = 'closed';

    public function __construct(
        public string $status,
        public ?BookingSettings $settings = null,
        public ?User $therapist = null,
        public ?string $currentSlug = null,
    ) {}
}
