<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Subscription;

use Spatie\LaravelData\Data;

/** The result of a Whish payment, sent once. */
final class WhishFlashData extends Data
{
    public function __construct(
        public string $type,
        public string $message,
    ) {}
}
