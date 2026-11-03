<?php

declare(strict_types=1);

namespace App\Core\Render\DTO;

final readonly class RenderedPage
{
    public function __construct(
        public string $html,
        public string $locale,
        public string $dir,
    ) {}
}
