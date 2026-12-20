<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

/**
 * The places one submit took in the created counters that only the transaction can name. The IP place is
 * taken before the transaction; the phone place is taken inside it, once the phone is known, and recorded
 * here so the one refund site around the whole submit can give it back, whatever happens after.
 */
final class SubmitPlaces
{
    public ?string $phoneHash = null;
}
