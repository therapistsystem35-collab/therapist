<?php

declare(strict_types=1);

namespace App\Core\Spa\DTO;

/**
 * What one host document carries: html/body attributes, head data, Vite entries,
 * and the bootstrap JSON (`spa` becomes window.__theralinkSpa, `document` is read by boot.ts).
 */
final readonly class SpaDocumentData
{
    /**
     * @param  list<string>  $viteEntries
     * @param  'panel'|'site'  $favicon
     * @param  array<string, mixed>  $spa
     * @param  array<string, mixed>  $document
     * @param  list<string>  $preloadImages
     * @param  list<string>  $preloadFonts  woff2 URLs
     * @param  string  $rootHtml  trusted static markup shown inside #root until the app renders (a first paint shell)
     */
    public function __construct(
        public string $lang,
        public ?string $dir,
        public string $portal,
        public ?string $theme,
        public string $title,
        public ?string $bodyClass,
        public array $viteEntries,
        public string $favicon,
        public array $spa,
        public array $document = [],
        public array $preloadImages = [],
        public array $preloadFonts = [],
        public string $rootHtml = '',
    ) {}
}
