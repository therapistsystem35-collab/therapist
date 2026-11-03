<?php

declare(strict_types=1);

namespace App\Core\Render\DTO;

/**
 * One rendered page. `head` holds the tags React hoists (title, meta, link) for the
 * document <head>; `body` is the #root markup the browser hydrates; `html` is both.
 */
final readonly class RenderedPage
{
    public function __construct(
        public string $html,
        public string $locale,
        public string $dir,
        public string $head = '',
        public string $body = '',
    ) {}
}
