<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Subscription;

use Spatie\LaravelData\Data;

/** A table cell: the shown (maybe shortened) text and the full text for its tooltip ('' when not shortened). */
final class TextWithTitleData extends Data
{
    public function __construct(
        public string $text,
        public string $title,
    ) {}
}
