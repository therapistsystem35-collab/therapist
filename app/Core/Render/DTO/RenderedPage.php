<?php

declare(strict_types=1);

namespace App\Core\Render\DTO;

/**
 * One rendered page. `head` holds every tag of the document `<head>` in order, with `<!--site-assets-->`
 * where the page's stylesheet and scripts go; `body` is the page markup; `html` is the renderer's raw
 * output. `assets` are Vite input paths (the stylesheet first, then the scripts); `htmlDir` and
 * `bodyClass` tell SiteDocument how the document differs from the default.
 */
final readonly class RenderedPage
{
    /**
     * @param  list<string>  $assets
     */
    public function __construct(
        public string $html,
        public string $locale,
        public string $dir,
        public string $head = '',
        public string $body = '',
        public array $assets = [],
        public bool $htmlDir = true,
        public ?string $bodyClass = null,
    ) {}
}
