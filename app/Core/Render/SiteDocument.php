<?php

declare(strict_types=1);

namespace App\Core\Render;

use App\Core\Render\DTO\RenderedPage;
use App\Core\Render\Support\SiteAssets;
use Illuminate\Foundation\Vite;
use Illuminate\Http\Response;
use RuntimeException;

/**
 * The host document of the site pages (resources/js/documents/site.html): doctype, `<html>`, the renderer's
 * head, the page markup. No bootstrap JSON, no React root: the browser takes nothing over.
 *
 * `npm run build` writes the template to bootstrap/ssr/documents/. The page's head carries `<!--site-assets-->`
 * where its stylesheet and scripts go (SiteAssets). The request nonce goes on every `<script`, so cached
 * markup never carries another visitor's nonce.
 */
final class SiteDocument
{
    private const string TEMPLATE = 'site';

    /** @var array<string, array{mtime: int, html: string}> */
    private static array $templates = [];

    private readonly string $builtDirectory;

    private readonly string $sourceDirectory;

    public function __construct(
        private readonly Vite $vite,
        private readonly SiteAssets $assets,
        ?string $builtDirectory = null,
        ?string $sourceDirectory = null,
    ) {
        $this->builtDirectory = $builtDirectory ?? base_path('bootstrap/ssr/documents');
        $this->sourceDirectory = $sourceDirectory ?? resource_path('js/documents');
    }

    public function render(RenderedPage $page, string $locale, string $dir, int $status = 200): Response
    {
        $nonce = $this->vite->cspNonce() ?? $this->vite->useCspNonce();

        $html = strtr($this->template(), [
            '<!--site-html-attrs-->' => $this->htmlAttributes($locale, $dir, $page->htmlDir),
            '<!--site-head-->' => str_replace('<!--site-assets-->', $this->assets->tags($page->assets), $page->head),
            '<!--site-body-attrs-->' => $page->bodyClass !== null && $page->bodyClass !== '' ? ' class="'.e($page->bodyClass).'"' : '',
            '<!--site-body-->' => $page->body,
        ]);

        // Last attribute, like production's tags (`<script type="application/ld+json" nonce="…">`).
        $html = (string) preg_replace('/<script\b(?![^>]*\bnonce=)([^>]*)>/i', '<script$1 nonce="'.e($nonce).'">', $html);

        return new Response($html, $status, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    private function htmlAttributes(string $locale, string $dir, bool $withDir): string
    {
        $pairs = ['lang="'.e($locale).'"'];

        if ($withDir) {
            $pairs[] = 'dir="'.e($dir).'"';
        }

        $pairs[] = 'data-portal="site"';

        return implode(' ', $pairs);
    }

    private function template(): string
    {
        $built = $this->builtDirectory.'/'.self::TEMPLATE.'.html';

        if (is_file($built)) {
            $mtime = (int) filemtime($built);
            $cached = self::$templates[$built] ?? null;

            if ($cached === null || $cached['mtime'] !== $mtime) {
                $cached = self::$templates[$built] = ['mtime' => $mtime, 'html' => (string) file_get_contents($built)];
            }

            return $cached['html'];
        }

        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException("Host document [{$built}] is missing. Run `npm run build`.");
        }

        return (string) file_get_contents($this->sourceDirectory.'/'.self::TEMPLATE.'.html');
    }
}
