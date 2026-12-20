<?php

declare(strict_types=1);

namespace App\Core\Render\DTO;

final readonly class RenderedMail
{
    public function __construct(
        public string $html,
        public string $text,
        public string $subject,
    ) {}
}
