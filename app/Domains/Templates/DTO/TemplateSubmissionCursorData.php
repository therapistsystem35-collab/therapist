<?php

declare(strict_types=1);

namespace App\Domains\Templates\DTO;

readonly class TemplateSubmissionCursorData
{
    public function __construct(
        public int $index,
        public int $total,
        public ?int $previousId,
        public ?int $nextId,
    ) {}
}
