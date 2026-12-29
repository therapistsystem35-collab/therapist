<?php

declare(strict_types=1);

namespace App\Http\Data\Patient\Portal;

use Spatie\LaravelData\Data;

/** A file attached to an exercise (an image or a PDF). */
final class ExerciseDocumentLinkData extends Data
{
    public function __construct(
        public string $id,
        public ?string $name,
        public bool $isImage,
    ) {}
}
