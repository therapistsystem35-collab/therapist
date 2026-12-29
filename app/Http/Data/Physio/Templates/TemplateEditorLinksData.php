<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Templates;

use Spatie\LaravelData\Data;

/** Where the editor's links go. */
final class TemplateEditorLinksData extends Data
{
    public function __construct(
        public string $library = '/physio-dashboard/templates',
    ) {}
}
