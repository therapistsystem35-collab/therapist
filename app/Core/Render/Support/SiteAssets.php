<?php

declare(strict_types=1);

namespace App\Core\Render\Support;

use Illuminate\Foundation\Vite;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Turns the Vite inputs of a site page (its stylesheet, then its enhancement scripts) into tags.
 *
 * Built: a stylesheet link per CSS entry (and per CSS a script's chunk carries), a modulepreload per static
 * import of each script, then the module scripts. URLs are `asset('build/'.file)`, which is what Vite::asset
 * gives (it also holds under the test fake). The manifest is read once per process. `vite dev`: the tags
 * Vite itself writes. An input the manifest does not list is logged and left out: the page still answers,
 * unstyled, instead of failing.
 */
final class SiteAssets
{
    /** @var array<string, array<string, array{file: string, imports?: list<string>, css?: list<string>}>> */
    private static array $manifests = [];

    public function __construct(private readonly Vite $vite) {}

    /**
     * @param  list<string>  $inputs
     */
    public function tags(array $inputs): string
    {
        if ($inputs === []) {
            return '';
        }

        if ($this->vite->isRunningHot()) {
            return (string) ($this->vite)($inputs);
        }

        $manifest = $this->manifest();
        $styles = [];
        $preloads = [];
        $scripts = [];

        foreach ($inputs as $input) {
            $chunk = $manifest[$input] ?? null;

            if ($chunk === null) {
                Log::warning('site.asset_missing', ['input' => $input]);

                continue;
            }

            if (str_ends_with($chunk['file'], '.css')) {
                $styles[asset('build/'.$chunk['file'])] = true;

                continue;
            }

            $scripts[asset('build/'.$chunk['file'])] = true;

            foreach ($chunk['css'] ?? [] as $file) {
                $styles[asset('build/'.$file)] = true;
            }

            foreach ($this->imports($manifest, $chunk) as $key) {
                $preloads[asset('build/'.$manifest[$key]['file'])] = true;
            }
        }

        return implode("\n", [
            ...array_map(static fn (string $url): string => '<link rel="stylesheet" href="'.e($url).'">', array_keys($styles)),
            ...array_map(static fn (string $url): string => '<link rel="modulepreload" href="'.e($url).'">', array_keys($preloads)),
            ...array_map(static fn (string $url): string => '<script type="module" src="'.e($url).'"></script>', array_keys($scripts)),
        ]);
    }

    /**
     * Manifest keys of every static import of a chunk, depth first, once each.
     *
     * @param  array<string, array{file: string, imports?: list<string>}>  $manifest
     * @param  array{file: string, imports?: list<string>}  $chunk
     * @return list<string>
     */
    private function imports(array $manifest, array $chunk, array &$seen = []): array
    {
        $keys = [];

        foreach ($chunk['imports'] ?? [] as $key) {
            if (isset($seen[$key]) || ! isset($manifest[$key])) {
                continue;
            }

            $seen[$key] = true;
            $keys = [...$keys, $key, ...$this->imports($manifest, $manifest[$key], $seen)];
        }

        return $keys;
    }

    /**
     * @return array<string, array{file: string, imports?: list<string>, css?: list<string>}>
     */
    private function manifest(): array
    {
        $path = public_path('build/manifest.json');

        if (isset(self::$manifests[$path])) {
            return self::$manifests[$path];
        }

        if (! is_file($path)) {
            if (! app()->environment(['local', 'testing'])) {
                throw new RuntimeException("Vite manifest [{$path}] is missing. Run `npm run build`.");
            }

            return [];
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        return self::$manifests[$path] = is_array($decoded) ? $decoded : [];
    }
}
