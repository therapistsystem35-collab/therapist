<?php

declare(strict_types=1);

namespace App\Core\Spa;

use App\Core\Spa\DTO\SpaDocumentData;
use Illuminate\Foundation\Vite;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use RuntimeException;

/**
 * Serves a React host document without Blade.
 *
 * The templates are resources/js/documents/*.html; `npm run build` (and `vite dev`) writes them with
 * boot.ts inlined to bootstrap/ssr/documents/. This class only fills their placeholders with data:
 * html/body attributes, head tags (title, csrf, nonce, favicons, Vite tags) and the bootstrap JSON.
 */
final class SpaDocument
{
    public const array TEMPLATES = ['app', 'auth', 'booking', 'public', 'site'];

    private const int JSON_FLAGS = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR;

    /** @var array<string, array{mtime: int, html: string}> */
    private static array $templates = [];

    private static bool $warnedSourceFallback = false;

    private readonly string $builtDirectory;

    private readonly string $sourceDirectory;

    public function __construct(
        private readonly Vite $vite,
        ?string $builtDirectory = null,
        ?string $sourceDirectory = null,
    ) {
        $this->builtDirectory = $builtDirectory ?? base_path('bootstrap/ssr/documents');
        $this->sourceDirectory = $sourceDirectory ?? resource_path('js/documents');
    }

    public static function make(string $template, SpaDocumentData $data, int $status = 200): Response
    {
        return app(self::class)->render($template, $data, $status);
    }

    public function render(string $template, SpaDocumentData $data, int $status = 200): Response
    {
        $nonce = $this->vite->cspNonce() ?? $this->vite->useCspNonce();

        $html = strtr($this->template($template), [
            '<!--app-html-attrs-->' => $this->htmlAttributes($data),
            '<!--app-body-attrs-->' => $data->bodyClass !== null && $data->bodyClass !== '' ? 'class="'.e($data->bodyClass).'"' : '',
            '<!--app-head-->' => $this->head($data, $nonce),
        ]);

        $html = $this->withScriptNonces($html, $nonce);

        $html = strtr($html, [
            '<!--app-data-->' => json_encode(['spa' => $data->spa, 'document' => [
                'portal' => $data->portal,
                'theme' => $data->theme,
                ...$data->document,
            ]], self::JSON_FLAGS),
            '<!--app-body-->' => $data->bodyHtml,
        ]);

        return new Response($html, $status, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    private function template(string $name): string
    {
        if (! in_array($name, self::TEMPLATES, true)) {
            throw new InvalidArgumentException("Unknown host document [{$name}].");
        }

        $built = $this->builtDirectory.'/'.$name.'.html';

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

        if (! self::$warnedSourceFallback) {
            self::$warnedSourceFallback = true;
            Log::warning('Host documents are not built; serving the source templates without boot.ts. Run `npm run build` or `npm run dev`.');
        }

        return str_replace('<!--app-boot-->', '', (string) file_get_contents($this->sourceDirectory.'/'.$name.'.html'));
    }

    private function htmlAttributes(SpaDocumentData $data): string
    {
        $attributes = ['lang' => $data->lang, 'dir' => $data->dir, 'data-portal' => $data->portal, 'data-theme' => $data->theme];
        $pairs = [];

        foreach ($attributes as $name => $value) {
            if ($value !== null) {
                $pairs[] = $name.'="'.e($value).'"';
            }
        }

        return implode(' ', $pairs);
    }

    private function head(SpaDocumentData $data, string $nonce): string
    {
        $tags = [
            $data->title !== '' ? '<title>'.e($data->title).'</title>' : '',
            '<meta name="csrf-token" content="'.e(csrf_token()).'">',
            '<meta name="csp-nonce" content="'.e($nonce).'" id="theralink-csp-nonce">',
            ...$this->favicons($data->favicon),
            $data->headHtml,
        ];

        foreach ($data->preloadImages as $url) {
            $type = str_ends_with((string) parse_url($url, PHP_URL_PATH), '.svg') ? ' type="image/svg+xml"' : '';
            $tags[] = '<link rel="preload" as="image" href="'.e($url).'"'.$type.'>';
        }

        $tags[] = (string) $this->vite->reactRefresh();
        $tags[] = (string) ($this->vite)($data->viteEntries);

        return implode("\n    ", array_filter($tags, static fn (string $tag): bool => $tag !== ''));
    }

    /**
     * @return list<string>
     */
    private function favicons(string $style): array
    {
        if ($style === 'none') {
            return [];
        }

        $path = public_path('favicon.ico');
        $version = is_file($path) ? (string) filemtime($path) : '';

        if ($style === 'panel') {
            return ['<link rel="icon" href="/favicon.ico?v='.$version.'">'];
        }

        return [
            '<link rel="icon" type="image/x-icon" href="'.e(asset('favicon.ico')).'?v='.$version.'" sizes="any">',
            '<link rel="icon" type="image/png" href="'.e(asset('favicon-32x32.png')).'?v='.$version.'" sizes="32x32">',
            '<link rel="apple-touch-icon" href="'.e(asset('apple-touch-icon.png')).'?v='.$version.'">',
        ];
    }

    /** Every <script> without a nonce gets the request's nonce (the template's own and any head tag). */
    private function withScriptNonces(string $html, string $nonce): string
    {
        return (string) preg_replace('/<script\b(?![^>]*\bnonce=)/i', '<script nonce="'.e($nonce).'"', $html);
    }
}
