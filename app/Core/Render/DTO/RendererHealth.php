<?php

declare(strict_types=1);

namespace App\Core\Render\DTO;

final readonly class RendererHealth
{
    /**
     * @param  bool  $reachable  GET /health answered 200
     * @param  string|null  $browser  'up' | 'down' (PDF Chromium), null when unreachable
     */
    public function __construct(
        public bool $reachable,
        public ?string $browser = null,
        public ?string $build = null,
        public ?string $error = null,
    ) {}
}
